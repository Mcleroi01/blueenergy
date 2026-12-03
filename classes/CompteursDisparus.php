<?php

/**
 * Module « Compteurs disparus ».
 *
 * Un compteur est « disparu » quand il a été envoyé en assignation de contrôle
 * mais n'apparaît dans aucune liste :
 *
 *  - INVISIBLE      : l'assignation existe en base mais les listes ne peuvent
 *                     pas l'afficher (elles font des INNER JOIN sur le client,
 *                     l'adresse, l'identificateur, le CVS, et filtrent par site
 *                     et par contrôleur) ;
 *  - NON_ENREGISTRE : la fiche est marquée « déjà assignée » mais aucune
 *                     assignation n'a jamais été écrite (INSERT en échec silencieux
 *                     de l'ancien import, alors que l'écran affichait « succès »).
 *
 * L'analyse photographie la situation dans t_compteur_disparu ; chaque cas est
 * ensuite traité (réassigné, libéré, ignoré) ou se résout tout seul si la donnée
 * manquante est corrigée ailleurs. Les cas traités sortent de la liste « À traiter »
 * mais restent consultables (historique).
 */
class CompteursDisparus
{
    const T_INVISIBLE = 'INVISIBLE';
    const T_NON_ENREGISTRE = 'NON_ENREGISTRE';

    const S_A_TRAITER = 'A_TRAITER';
    const S_RECUPERE = 'RECUPERE';
    const S_LIBERE = 'LIBERE';
    const S_IGNORE = 'IGNORE';
    const S_RESOLU = 'RESOLU';

    /** Nom du verrou MySQL (GET_LOCK) qui empêche deux analyses simultanées. */
    const VERROU_ANALYSE = 'compteurs_disparus_analyse';

    /** Raisons => [libellé court, explication, corrigeable par simple réassignation] */
    const RAISONS = [
        'CONTROLEUR'     => ['Aucun contrôleur valide', "Le contrôleur de l'assignation n'existe plus (ou n'a jamais été renseigné) : personne ne la voit sur le terrain.", true],
        'SITE'           => ['Site différent', "La fiche est d'un autre site que le contrôleur : la liste du contrôleur ne montre que les fiches de son site.", true],
        'SITE_VIDE'      => ['Fiche sans site', "La fiche n'a pas de site : elle n'apparaît dans la liste d'aucun site.", false],
        'CLIENT'         => ['Client introuvable', "Le client de la fiche n'existe pas : la liste ne peut pas afficher la ligne.", false],
        'ADRESSE'        => ['Adresse introuvable', "L'adresse de la fiche n'existe pas.", false],
        'QUARTIER'       => ['Quartier introuvable', "Le quartier de l'adresse n'existe pas dans les paramètres.", false],
        'COMMUNE'        => ['Commune introuvable', "La commune de l'adresse n'existe pas dans les paramètres.", false],
        'AVENUE'         => ['Avenue introuvable', "L'avenue de l'adresse n'existe pas dans les paramètres.", false],
        'IDENTIFICATEUR' => ['Identificateur introuvable', "L'identificateur de la fiche n'existe plus.", false],
        'CVS'            => ['CVS introuvable', "Le CVS de la fiche n'existe pas : l'application mobile ne peut pas l'afficher.", false],
        'FICHE_ABSENTE'  => ['Fiche introuvable', "La fiche d'identification de l'assignation n'existe plus.", false],
    ];

    const STATUTS = [
        self::S_A_TRAITER => 'À traiter',
        self::S_RECUPERE  => 'Récupérés',
        self::S_LIBERE    => 'Libérés',
        self::S_RESOLU    => 'Résolus ailleurs',
        self::S_IGNORE    => 'Ignorés',
    ];

    private PDO $db;
    private $user;

    public function __construct(PDO $db, $user)
    {
        $this->db = $db;
        $this->user = $user;
    }

    /** Les tables du module existent-elles (migration exécutée) ? */
    public function tablesPresentes(): bool
    {
        // La connexion de l'application est en ERRMODE_WARNING : une table absente
        // renvoie false au lieu de lever une exception. On teste les deux.
        $ancien = $this->db->getAttribute(PDO::ATTR_ERRMODE);
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        try {
            foreach (['t_compteur_disparu', 't_compteur_disparu_analyse'] as $t) {
                if ($this->db->query("SELECT 1 FROM $t LIMIT 1") === false) {
                    return false;
                }
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        } finally {
            $this->db->setAttribute(PDO::ATTR_ERRMODE, $ancien);
        }
    }

    /** query() qui lève une exception au lieu de renvoyer false (mode WARNING de l'application). */
    private function q(string $sql): \PDOStatement
    {
        $st = $this->db->query($sql);
        if ($st === false) {
            $err = $this->db->errorInfo();
            throw new \RuntimeException("Erreur SQL : " . ($err[2] ?? 'inconnue'));
        }
        return $st;
    }

    private function avecExceptions(callable $f)
    {
        $ancien = $this->db->getAttribute(PDO::ATTR_ERRMODE);
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        try {
            return $f();
        } finally {
            $this->db->setAttribute(PDO::ATTR_ERRMODE, $ancien);
        }
    }

    // ==================================================================
    // DÉTECTION
    // ==================================================================

    /** Colonnes « la fiche peut-elle être affichée » (alias md). */
    private const SQL_FICHE_FLAGS = "
            md.id_                    AS md_id,
            md.num_compteur_actuel    AS compteur,
            md.ref_site_identif       AS site_fiche,
            (ic.id IS NOT NULL)                     AS ok_client,
            (la.id IS NOT NULL)                     AS ok_adresse,
            (eq.`code` IS NOT NULL)                 AS ok_quartier,
            (ec.`code` IS NOT NULL)                 AS ok_commune,
            (ea.`code` IS NOT NULL)                 AS ok_avenue,
            (ident.code_utilisateur IS NOT NULL)    AS ok_identificateur,
            (cvs.`code` IS NOT NULL)                AS ok_cvs";

    private const SQL_FICHE_JOINS = "
        LEFT JOIN t_param_identite ic        ON ic.id = md.client_id
        LEFT JOIN t_log_adresses la          ON la.id = md.adresse_id
        LEFT JOIN t_param_adresse_entity eq  ON eq.`code` = la.quartier_id
        LEFT JOIN t_param_adresse_entity ec  ON ec.`code` = la.commune_id
        LEFT JOIN t_param_adresse_entity ea  ON ea.`code` = la.avenue
        LEFT JOIN t_utilisateurs ident       ON ident.code_utilisateur = md.identificateur
        LEFT JOIN t_param_cvs cvs            ON cvs.`code` = md.cvs_id";

    private const SQL_FICHE_KO = "
            COALESCE(md.ref_site_identif, '') = ''
         OR ic.id IS NULL OR la.id IS NULL
         OR eq.`code` IS NULL OR ec.`code` IS NULL OR ea.`code` IS NULL
         OR ident.code_utilisateur IS NULL OR cvs.`code` IS NULL";

    /** Raisons liées aux données de la fiche (non corrigeables par réassignation). */
    private static function raisonsFiche(array $r): array
    {
        if (empty($r['md_id'])) {
            return ['FICHE_ABSENTE'];
        }
        $x = [];
        if (trim((string)$r['site_fiche']) === '') $x[] = 'SITE_VIDE';
        if (!$r['ok_client']) $x[] = 'CLIENT';
        if (!$r['ok_adresse']) {
            $x[] = 'ADRESSE';
        } else {
            if (!$r['ok_quartier']) $x[] = 'QUARTIER';
            if (!$r['ok_commune']) $x[] = 'COMMUNE';
            if (!$r['ok_avenue']) $x[] = 'AVENUE';
        }
        if (!$r['ok_identificateur']) $x[] = 'IDENTIFICATEUR';
        if (!$r['ok_cvs']) $x[] = 'CVS';
        return $x;
    }

    private static function estReassignable(array $raisons): bool
    {
        foreach ($raisons as $c) {
            if (empty(self::RAISONS[$c][2])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Assignations de contrôle valides mais invisibles.
     * @param string|null $idAssign pour revérifier un seul cas
     */
    private function detecterInvisibles(?string $idAssign = null): array
    {
        $sql = "SELECT a.id_assign, a.id_fiche_identif, a.datesys,
                cr.nom_complet AS assigne_par,
                COALESCE(NULLIF(a.id_technicien, ''), NULLIF(a.id_controleur_quality, '')) AS ctl_code,
                tech.code_utilisateur AS ctl_ok, tech.nom_complet AS ctl_nom, tech.site_id AS ctl_site,
                " . self::SQL_FICHE_FLAGS . "
            FROM t_param_assignation a
            LEFT JOIN t_main_data md        ON md.id_ = a.id_fiche_identif
            " . self::SQL_FICHE_JOINS . "
            LEFT JOIN t_utilisateurs tech   ON tech.code_utilisateur = COALESCE(NULLIF(a.id_technicien, ''), NULLIF(a.id_controleur_quality, ''))
            LEFT JOIN t_utilisateurs cr     ON cr.code_utilisateur = a.n_user_create
            WHERE a.type_assignation = '1'
              AND COALESCE(a.annule, 0) = 0
              AND COALESCE(a.is_valid, 1) = 1
              " . ($idAssign !== null ? "AND a.id_assign = :id" : "") . "
              AND ( md.id_ IS NULL OR " . self::SQL_FICHE_KO . "
                 OR tech.code_utilisateur IS NULL
                 OR (COALESCE(tech.site_id, '') <> '' AND md.ref_site_identif <> tech.site_id) )";
        $st = $this->db->prepare($sql);
        $st->execute($idAssign !== null ? [':id' => $idAssign] : []);

        $out = [];
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $raisons = self::raisonsFiche($r);
            if (empty($r['ctl_ok'])) {
                $raisons[] = 'CONTROLEUR';
            } elseif (!empty($r['md_id']) && trim((string)$r['ctl_site']) !== ''
                && trim((string)$r['site_fiche']) !== '' && (string)$r['site_fiche'] !== (string)$r['ctl_site']) {
                $raisons[] = 'SITE';
            }
            if (!$raisons) {
                continue;
            }
            $out['INV:' . $r['id_assign']] = [
                'type_cas' => self::T_INVISIBLE,
                'id_assign' => $r['id_assign'],
                'id_fiche' => $r['id_fiche_identif'],
                'compteur' => $r['compteur'],
                'site_fiche' => $r['site_fiche'],
                'controleur_code' => $r['ctl_code'],
                'controleur_nom' => $r['ctl_nom'],
                'assigne_par' => $r['assigne_par'],
                'date_assignation' => $r['datesys'],
                'raisons' => $raisons,
            ];
        }
        return $out;
    }

    /**
     * Fiches marquées « déjà assignées » sans aucune assignation en base.
     * @param array|null $idsFiche pour revérifier certains cas
     */
    private function detecterNonEnregistres(?array $idsFiche = null): array
    {
        $params = [];
        $filtre = '';
        if ($idsFiche !== null) {
            if (!$idsFiche) {
                return [];
            }
            $ph = [];
            foreach (array_values($idsFiche) as $i => $v) {
                $ph[] = ':f' . $i;
                $params[':f' . $i] = $v;
            }
            $filtre = 'AND md.id_ IN (' . implode(',', $ph) . ')';
        }
        $st = $this->db->prepare("SELECT " . self::SQL_FICHE_FLAGS . "
            FROM t_main_data md
            " . self::SQL_FICHE_JOINS . "
            WHERE md.deja_assigner = 1 AND md.est_installer = 1 AND md.annule = 0 $filtre");
        $st->execute($params);
        $cand = [];
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $cand[(string)$r['md_id']] = $r;
        }
        if (!$cand) {
            return [];
        }

        // Fiches qui ont au moins une assignation (quel que soit son état).
        // Par lots d'identifiants : l'index de t_param_assignation reste utilisé
        // même si les jeux de caractères des deux tables diffèrent.
        $avecAssign = [];
        foreach (array_chunk(array_keys($cand), 500) as $lot) {
            $ph = implode(',', array_fill(0, count($lot), '?'));
            $s2 = $this->db->prepare("SELECT DISTINCT id_fiche_identif FROM t_param_assignation WHERE id_fiche_identif IN ($ph)");
            $s2->execute($lot);
            foreach ($s2->fetchAll(PDO::FETCH_COLUMN) as $f) {
                $avecAssign[(string)$f] = true;
            }
        }

        $out = [];
        foreach ($cand as $id => $r) {
            if (isset($avecAssign[$id])) {
                continue;
            }
            $out['NE:' . $id] = [
                'type_cas' => self::T_NON_ENREGISTRE,
                'id_assign' => null,
                'id_fiche' => $id,
                'compteur' => $r['compteur'],
                'site_fiche' => $r['site_fiche'],
                'controleur_code' => null,
                'controleur_nom' => null,
                'assigne_par' => null,
                'date_assignation' => null,
                'raisons' => self::raisonsFiche($r),
            ];
        }
        return $out;
    }

    /**
     * Relance l'analyse complète et met à jour le suivi.
     * - nouveau cas            => À traiter
     * - cas À traiter disparu  => Résolu ailleurs (la donnée a été corrigée)
     * - cas traité qui revient => rouvert (À traiter)
     */
    public function analyser(): array
    {
        return $this->avecExceptions(function () {
            // Verrou serveur : une seule analyse à la fois (les lectures sur les tables MyISAM sont lourdes).
            $verrou = $this->q("SELECT GET_LOCK('" . self::VERROU_ANALYSE . "', 0)")->fetchColumn();
            if ((string)$verrou !== '1') {
                throw new \RuntimeException("Une analyse est déjà en cours (lancée par un autre utilisateur). Réessayez dans quelques minutes.");
            }
            try {
                return $this->analyserSansVerrou();
            } finally {
                $this->db->query("SELECT RELEASE_LOCK('" . self::VERROU_ANALYSE . "')");
            }
        });
    }

    private function analyserSansVerrou(): array
    {
            $t0 = microtime(true);
            $detectes = $this->detecterInvisibles() + $this->detecterNonEnregistres();

            $existants = [];
            foreach ($this->q("SELECT id, cle, statut FROM t_compteur_disparu") as $r) {
                $existants[$r['cle']] = $r;
            }

            $nouveaux = $resolus = $rouverts = 0;
            $this->db->beginTransaction();
            try {
                $ins = $this->db->prepare("INSERT INTO t_compteur_disparu
                    (cle, type_cas, id_assign, id_fiche, compteur, site_fiche, controleur_code, controleur_nom,
                     assigne_par, date_assignation, raisons, reassignable, statut, date_detection, date_verification)
                    VALUES (:cle, :type_cas, :id_assign, :id_fiche, :compteur, :site_fiche, :controleur_code, :controleur_nom,
                     :assigne_par, :date_assignation, :raisons, :reassignable, 'A_TRAITER', NOW(), NOW())");
                $maj = $this->db->prepare("UPDATE t_compteur_disparu SET
                    compteur = :compteur, site_fiche = :site_fiche, controleur_code = :controleur_code,
                    controleur_nom = :controleur_nom, raisons = :raisons, reassignable = :reassignable,
                    date_verification = NOW() WHERE id = :id");
                $rouvre = $this->db->prepare("UPDATE t_compteur_disparu SET statut = 'A_TRAITER',
                    action_detail = CONCAT('Réapparu à l''analyse du ', DATE_FORMAT(NOW(), '%d/%m/%Y'), ' (avant : ', COALESCE(action_detail, statut), ')')
                    WHERE id = :id");

                foreach ($detectes as $cle => $d) {
                    $v = [
                        ':compteur' => $d['compteur'],
                        ':site_fiche' => $d['site_fiche'],
                        ':controleur_code' => $d['controleur_code'],
                        ':controleur_nom' => $d['controleur_nom'],
                        ':raisons' => implode(',', $d['raisons']),
                        ':reassignable' => self::estReassignable($d['raisons']) ? 1 : 0,
                    ];
                    if (!isset($existants[$cle])) {
                        $ins->execute($v + [
                            ':cle' => $cle,
                            ':type_cas' => $d['type_cas'],
                            ':id_assign' => $d['id_assign'],
                            ':id_fiche' => $d['id_fiche'],
                            ':assigne_par' => $d['assigne_par'],
                            ':date_assignation' => $d['date_assignation'],
                        ]);
                        $nouveaux++;
                        continue;
                    }
                    $e = $existants[$cle];
                    $maj->execute($v + [':id' => $e['id']]);
                    if (in_array($e['statut'], [self::S_RECUPERE, self::S_LIBERE, self::S_RESOLU], true)) {
                        $rouvre->execute([':id' => $e['id']]);
                        $rouverts++;
                    }
                }

                $res = $this->db->prepare("UPDATE t_compteur_disparu SET statut = 'RESOLU', date_traitement = NOW(),
                    traite_par = NULL, traite_par_nom = 'Analyse automatique',
                    action_detail = 'Plus détecté : la fiche ou l''assignation a été corrigée en dehors du module'
                    WHERE id = :id AND statut = 'A_TRAITER'");
                foreach ($existants as $cle => $e) {
                    if ($e['statut'] === self::S_A_TRAITER && !isset($detectes[$cle])) {
                        $res->execute([':id' => $e['id']]);
                        $resolus++;
                    }
                }

                $duree = (int)round((microtime(true) - $t0) * 1000);
                $this->db->prepare("INSERT INTO t_compteur_disparu_analyse
                    (date_analyse, par_code, par_nom, nb_detectes, nb_nouveaux, nb_resolus, nb_rouverts, duree_ms)
                    VALUES (NOW(), ?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$this->user->code_utilisateur ?? null, $this->user->nom_complet ?? null, count($detectes), $nouveaux, $resolus, $rouverts, $duree]);
                $this->db->commit();
            } catch (\Throwable $ex) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $ex;
            }

            $r = ['detectes' => count($detectes), 'nouveaux' => $nouveaux, 'resolus' => $resolus, 'rouverts' => $rouverts, 'duree_ms' => $duree];
            $this->audit('Analyse des compteurs disparus', "détectés={$r['detectes']} nouveaux=$nouveaux résolus=$resolus");
            return $r;
    }

    public function derniereAnalyse(): ?array
    {
        try {
            $r = $this->q("SELECT * FROM t_compteur_disparu_analyse ORDER BY date_analyse DESC, id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            return $r ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ==================================================================
    // CONSULTATION
    // ==================================================================

    private function where(string $statut, array $f, array &$p): string
    {
        $w = ["statut = :statut"];
        $p[':statut'] = $statut;
        if (!empty($f['type']) && in_array($f['type'], [self::T_INVISIBLE, self::T_NON_ENREGISTRE], true)) {
            $w[] = "type_cas = :type";
            $p[':type'] = $f['type'];
        }
        if (!empty($f['raison']) && isset(self::RAISONS[$f['raison']])) {
            $w[] = "FIND_IN_SET(:raison, raisons) > 0";
            $p[':raison'] = $f['raison'];
        }
        if (isset($f['site']) && $f['site'] !== '') {
            $w[] = "COALESCE(site_fiche, '') = :site";
            $p[':site'] = $f['site'];
        }
        if (isset($f['reassignable']) && $f['reassignable'] !== '') {
            $w[] = "reassignable = :reass";
            $p[':reass'] = $f['reassignable'] ? 1 : 0;
        }
        if (!empty($f['q'])) {
            $w[] = "(compteur LIKE :q1 OR id_fiche LIKE :q2 OR controleur_nom LIKE :q3 OR assigne_par LIKE :q4 OR traite_par_nom LIKE :q5)";
            $q = '%' . $f['q'] . '%';
            $p += [':q1' => $q, ':q2' => $q, ':q3' => $q, ':q4' => $q, ':q5' => $q];
        }
        return implode(' AND ', $w);
    }

    public function lister(string $statut, array $f, int $page = 1, int $parPage = 50): array
    {
        $p = [];
        $w = $this->where($statut, $f, $p);
        $st = $this->db->prepare("SELECT COUNT(*) FROM t_compteur_disparu WHERE $w");
        $st->execute($p);
        $total = (int)$st->fetchColumn();

        $ordre = $statut === self::S_A_TRAITER
            ? "reassignable DESC, date_detection DESC, id DESC"
            : "date_traitement DESC, id DESC";
        $offset = max(0, ($page - 1) * $parPage);
        $st = $this->db->prepare("SELECT * FROM t_compteur_disparu WHERE $w ORDER BY $ordre LIMIT " . (int)$offset . ", " . (int)$parPage);
        $st->execute($p);
        return ['total' => $total, 'lignes' => $st->fetchAll(PDO::FETCH_ASSOC)];
    }

    /** Toutes les lignes filtrées (export). */
    public function exporter(string $statut, array $f): array
    {
        $p = [];
        $w = $this->where($statut, $f, $p);
        $st = $this->db->prepare("SELECT * FROM t_compteur_disparu WHERE $w ORDER BY date_detection DESC, id DESC");
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function compteursParStatut(): array
    {
        $c = array_fill_keys(array_keys(self::STATUTS), 0);
        foreach ($this->q("SELECT statut, COUNT(*) n FROM t_compteur_disparu GROUP BY statut") as $r) {
            $c[$r['statut']] = (int)$r['n'];
        }
        return $c;
    }

    /** Indicateurs de la liste À traiter. */
    public function indicateurs(): array
    {
        $i = ['total' => 0, 'reassignables' => 0, 'a_corriger' => 0, 'invisibles' => 0, 'non_enregistres' => 0, 'raisons' => []];
        foreach ($this->q("SELECT type_cas, reassignable, raisons, COUNT(*) n FROM t_compteur_disparu
                WHERE statut = 'A_TRAITER' GROUP BY type_cas, reassignable, raisons") as $r) {
            $n = (int)$r['n'];
            $i['total'] += $n;
            $i[$r['reassignable'] ? 'reassignables' : 'a_corriger'] += $n;
            $i[$r['type_cas'] === self::T_INVISIBLE ? 'invisibles' : 'non_enregistres'] += $n;
            foreach (array_filter(explode(',', (string)$r['raisons'])) as $code) {
                $i['raisons'][$code] = ($i['raisons'][$code] ?? 0) + $n;
            }
        }
        arsort($i['raisons']);
        return $i;
    }

    public function sites(): array
    {
        return $this->q("SELECT DISTINCT COALESCE(site_fiche, '') FROM t_compteur_disparu ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
    }

    /** code_site => nom du site (pour afficher autre chose qu'un identifiant technique). */
    public function nomsSites(): array
    {
        try {
            $m = [];
            foreach ($this->q("SELECT code_site, intitule_site FROM t_param_site_production") as $r) {
                $m[(string)$r['code_site']] = (string)$r['intitule_site'];
            }
            return $m;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Contrôleurs proposés pour une réassignation (groupes du service Contrôle, actifs). */
    public function controleurs(): array
    {
        $sql = "SELECT u.code_utilisateur, u.nom_complet, u.nom_utilisateur, u.site_id, u.chef_equipe_id, u.id_organisme,
                       sp.intitule_site
                FROM t_utilisateurs u
                LEFT JOIN ts_group_user g ON g.id_group = u.id_group
                LEFT JOIN t_param_site_production sp ON sp.code_site = u.site_id
                WHERE COALESCE(u.activated, '1') = '1' %s
                ORDER BY sp.intitule_site, u.nom_complet";
        try {
            $r = $this->q(sprintf($sql, "AND g.id_service = '1'"))->fetchAll(PDO::FETCH_ASSOC);
            if (!$r) {
                $r = $this->q(sprintf($sql, ''))->fetchAll(PDO::FETCH_ASSOC);
            }
            return $r;
        } catch (\Throwable $e) {
            return [];
        }
    }

    // ==================================================================
    // ACTIONS
    // ==================================================================

    private function charger(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->db->prepare("SELECT * FROM t_compteur_disparu WHERE id IN ($ph)");
        $st->execute($ids);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private function marquer(int $id, string $statut, string $detail, ?string $nouvelAssign = null): void
    {
        $this->db->prepare("UPDATE t_compteur_disparu SET statut = ?, date_traitement = NOW(), traite_par = ?,
                traite_par_nom = ?, action_detail = ?, nouvel_id_assign = COALESCE(?, nouvel_id_assign) WHERE id = ?")
            ->execute([
                $statut,
                $this->user->code_utilisateur ?? null,
                $this->user->nom_complet ?? ($this->user->nom_utilisateur ?? null),
                mb_substr($detail, 0, 500),
                $nouvelAssign,
                $id,
            ]);
    }

    /** Recalcule un cas à l'instant T : [raisons] ou null s'il n'est plus disparu. */
    private function etatActuel(array $c): ?array
    {
        if ($c['type_cas'] === self::T_INVISIBLE) {
            $d = $this->detecterInvisibles($c['id_assign']);
        } else {
            $d = $this->detecterNonEnregistres([$c['id_fiche']]);
        }
        $d = reset($d);
        return $d ? $d['raisons'] : null;
    }

    private function libellesRaisons(array $codes): string
    {
        return implode(', ', array_map(fn($c) => self::RAISONS[$c][0] ?? $c, $codes));
    }

    /**
     * Réassigne les cas à un contrôleur. Chaque cas est revérifié et validé :
     * la fiche doit être complète et du même site que le contrôleur, sinon il est refusé
     * avec la raison (rien n'est écrit pour lui).
     */
    public function reassigner(array $ids, string $codeControleur): array
    {
        return $this->avecExceptions(function () use ($ids, $codeControleur) {
            $out = ['ok' => 0, 'refus' => []];
            $st = $this->db->prepare("SELECT code_utilisateur, nom_complet, site_id, chef_equipe_id, id_organisme, activated
                FROM t_utilisateurs WHERE code_utilisateur = ?");
            $st->execute([$codeControleur]);
            $ctl = $st->fetch(PDO::FETCH_ASSOC);
            if (!$ctl) {
                $out['refus'][] = ['compteur' => '—', 'message' => "Contrôleur introuvable"];
                return $out;
            }
            $nomCtl = $ctl['nom_complet'] ?: $ctl['code_utilisateur'];
            if (trim((string)$ctl['id_organisme']) === '' || trim((string)$ctl['chef_equipe_id']) === '') {
                $manque = trim((string)$ctl['id_organisme']) === '' ? "d'organisme/équipe" : "de chef d'équipe";
                $out['refus'][] = ['compteur' => '—', 'message' => "Le contrôleur « $nomCtl » n'a pas $manque : compléter sa fiche utilisateur avant de lui assigner des compteurs"];
                return $out;
            }

            $noms = $this->nomsSites();
            $nomSite = fn($code) => $noms[(string)$code] ?? (string)$code;
            foreach ($this->charger($ids) as $c) {
                $num = $c['compteur'] ?: $c['id_fiche'];
                if ($c['statut'] !== self::S_A_TRAITER) {
                    $out['refus'][] = ['compteur' => $num, 'message' => 'Déjà traité'];
                    continue;
                }
                $raisons = $this->etatActuel($c);
                if ($raisons === null) {
                    $this->marquer((int)$c['id'], self::S_RESOLU, 'Plus disparu au moment de la réassignation (corrigé ailleurs)');
                    $out['refus'][] = ['compteur' => $num, 'message' => "N'était plus disparu : classé « Résolu ailleurs »"];
                    continue;
                }
                $bloquants = array_values(array_filter($raisons, fn($r) => empty(self::RAISONS[$r][2])));
                if ($bloquants) {
                    $out['refus'][] = ['compteur' => $num, 'message' => 'Fiche à corriger d\'abord : ' . $this->libellesRaisons($bloquants)];
                    continue;
                }
                $siteFiche = (string)$c['site_fiche'];
                if (trim((string)$ctl['site_id']) !== '' && $siteFiche !== (string)$ctl['site_id']) {
                    $out['refus'][] = ['compteur' => $num, 'message' => "Fiche du site « " . $nomSite($siteFiche) . " », contrôleur du site « " . $nomSite($ctl['site_id']) . " » : choisir un contrôleur du site de la fiche"];
                    continue;
                }

                // t_param_assignation et t_main_data sont en MyISAM : le rollBack ne les annule pas.
                // Chaque écriture sur ces tables enregistre ici son « annulation » explicite.
                $annulations = [];
                try {
                    $this->db->beginTransaction();
                    if ($c['type_cas'] === self::T_INVISIBLE) {
                        $avant = $this->db->prepare("SELECT id_technicien, id_chef_operation, id_organe, n_user_update, date_update
                            FROM t_param_assignation WHERE id_assign = ?");
                        $avant->execute([$c['id_assign']]);
                        $av = $avant->fetch(PDO::FETCH_ASSOC);
                        if (!$av) {
                            throw new \RuntimeException("L'assignation n'existe plus");
                        }
                        $annulations[] = function () use ($av, $c) {
                            $this->db->prepare("UPDATE t_param_assignation SET id_technicien = ?, id_chef_operation = ?, id_organe = ?,
                                    n_user_update = ?, date_update = ? WHERE id_assign = ?")
                                ->execute([$av['id_technicien'], $av['id_chef_operation'], $av['id_organe'],
                                    $av['n_user_update'], $av['date_update'], $c['id_assign']]);
                        };
                        $u = $this->db->prepare("UPDATE t_param_assignation SET id_technicien = :t, id_chef_operation = :ch,
                                id_organe = :o, n_user_update = :u, date_update = NOW()
                            WHERE id_assign = :id AND COALESCE(annule, 0) = 0 AND COALESCE(is_valid, 1) = 1");
                        $u->execute([':t' => $ctl['code_utilisateur'], ':ch' => $ctl['chef_equipe_id'], ':o' => $ctl['id_organisme'],
                            ':u' => $this->user->code_utilisateur ?? null, ':id' => $c['id_assign']]);
                        if ($u->rowCount() !== 1) {
                            throw new \RuntimeException("L'assignation n'est plus valide (exécutée ou annulée entre-temps)");
                        }
                        $idAssign = $c['id_assign'];
                        $detail = "Assignation existante transférée à « $nomCtl »"
                            . ($c['controleur_nom'] ? " (avant : {$c['controleur_nom']})" : '');
                    } else {
                        $v = $this->db->prepare("SELECT 1 FROM t_param_assignation WHERE id_fiche_identif = ? AND COALESCE(annule, 0) = 0 AND COALESCE(is_valid, 1) = 1 LIMIT 1");
                        $v->execute([$c['id_fiche']]);
                        if ($v->fetchColumn()) {
                            throw new \RuntimeException("La fiche a déjà une assignation valide");
                        }
                        $idAssign = $this->nouvelId();
                        $this->db->prepare("INSERT INTO t_param_assignation (id_assign, id_organe, id_fiche_identif, datesys, n_user_create,
                                type_assignation, id_chef_operation, id_controleur_quality, id_technicien)
                            VALUES (:id_assign, :id_organe, :id_fiche, :datesys, :n_user_create, '1', :id_chef, '', :id_technicien)")
                            ->execute([
                                ':id_assign' => $idAssign,
                                ':id_organe' => $ctl['id_organisme'],
                                ':id_fiche' => $c['id_fiche'],
                                ':datesys' => date('Y-m-d H:i:s'),
                                ':n_user_create' => $this->user->code_utilisateur ?? null,
                                ':id_chef' => $ctl['chef_equipe_id'],
                                ':id_technicien' => $ctl['code_utilisateur'],
                            ]);
                        $annulations[] = function () use ($idAssign) {
                            $this->db->prepare("DELETE FROM t_param_assignation WHERE id_assign = ?")->execute([$idAssign]);
                        };
                        $annulations[] = $this->annulationDejaAssigner((string)$c['id_fiche']);
                        $this->db->prepare("UPDATE t_main_data SET deja_assigner = 1 WHERE id_ = ?")->execute([$c['id_fiche']]);
                        $detail = "Nouvelle assignation créée pour « $nomCtl »";
                    }
                    $this->marquer((int)$c['id'], self::S_RECUPERE, $detail, $idAssign);
                    $this->db->prepare("UPDATE t_compteur_disparu SET controleur_code = ?, controleur_nom = ? WHERE id = ?")
                        ->execute([$ctl['code_utilisateur'], $nomCtl, $c['id']]);
                    $this->db->commit();
                    $out['ok']++;
                    $this->audit('Compteur disparu récupéré (réassigné)', "compteur=$num -> $nomCtl");
                } catch (\Throwable $e) {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                    $out['refus'][] = ['compteur' => $num, 'message' => ($e instanceof \RuntimeException ? $e->getMessage() : "Échec d'enregistrement : " . $e->getMessage())
                        . $this->compenser($annulations, "réassignation compteur=$num")];
                }
            }
            return $out;
        });
    }

    /**
     * Libère les compteurs : ils redeviennent assignables normalement.
     *  - INVISIBLE      : l'assignation fantôme est annulée (pas supprimée : traçable) ;
     *  - NON_ENREGISTRE : le marqueur « déjà assigné » est retiré.
     */
    public function liberer(array $ids, string $motif = ''): array
    {
        return $this->avecExceptions(function () use ($ids, $motif) {
            $out = ['ok' => 0, 'refus' => []];
            $motif = trim($motif);
            foreach ($this->charger($ids) as $c) {
                $num = $c['compteur'] ?: $c['id_fiche'];
                if ($c['statut'] !== self::S_A_TRAITER) {
                    $out['refus'][] = ['compteur' => $num, 'message' => 'Déjà traité'];
                    continue;
                }
                $annulations = [];   // écritures MyISAM à défaire explicitement en cas d'échec
                try {
                    $this->db->beginTransaction();
                    if ($c['type_cas'] === self::T_INVISIBLE) {
                        $avant = $this->db->prepare("SELECT annule, motif_annule, n_user_annule, n_user_update, date_update
                            FROM t_param_assignation WHERE id_assign = ?");
                        $avant->execute([$c['id_assign']]);
                        if ($av = $avant->fetch(PDO::FETCH_ASSOC)) {
                            $annulations[] = function () use ($av, $c) {
                                $this->db->prepare("UPDATE t_param_assignation SET annule = ?, motif_annule = ?, n_user_annule = ?,
                                        n_user_update = ?, date_update = ? WHERE id_assign = ?")
                                    ->execute([$av['annule'], $av['motif_annule'], $av['n_user_annule'],
                                        $av['n_user_update'], $av['date_update'], $c['id_assign']]);
                            };
                        }
                        $this->db->prepare("UPDATE t_param_assignation SET annule = 1, motif_annule = :m, n_user_annule = :u,
                                n_user_update = :u2, date_update = NOW()
                            WHERE id_assign = :id AND COALESCE(annule, 0) = 0")
                            ->execute([':m' => mb_substr('Compteur disparu : assignation libérée' . ($motif ? " — $motif" : ''), 0, 100),
                                ':u' => $this->user->code_utilisateur ?? null, ':u2' => $this->user->code_utilisateur ?? null, ':id' => $c['id_assign']]);
                    }
                    // Retirer le marqueur seulement si plus aucune assignation valide
                    if ($c['id_fiche']) {
                        $v = $this->db->prepare("SELECT 1 FROM t_param_assignation WHERE id_fiche_identif = ? AND COALESCE(annule, 0) = 0 AND COALESCE(is_valid, 1) = 1 LIMIT 1");
                        $v->execute([$c['id_fiche']]);
                        if (!$v->fetchColumn()) {
                            $annulations[] = $this->annulationDejaAssigner((string)$c['id_fiche']);
                            $this->db->prepare("UPDATE t_main_data SET deja_assigner = 0 WHERE id_ = ?")->execute([$c['id_fiche']]);
                        }
                    }
                    $detail = $c['type_cas'] === self::T_INVISIBLE
                        ? 'Assignation invisible annulée, compteur de nouveau assignable'
                        : 'Marqueur « déjà assigné » retiré, compteur de nouveau assignable';
                    $this->marquer((int)$c['id'], self::S_LIBERE, $detail . ($motif ? " — $motif" : ''));
                    $this->db->commit();
                    $out['ok']++;
                    $this->audit('Compteur disparu libéré', "compteur=$num");
                } catch (\Throwable $e) {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                    $out['refus'][] = ['compteur' => $num, 'message' => "Échec : " . $e->getMessage()
                        . $this->compenser($annulations, "libération compteur=$num")];
                }
            }
            return $out;
        });
    }

    /** Prépare la remise de t_main_data.deja_assigner à sa valeur actuelle (lue maintenant). */
    private function annulationDejaAssigner(string $idFiche): callable
    {
        $st = $this->db->prepare("SELECT deja_assigner FROM t_main_data WHERE id_ = ?");
        $st->execute([$idFiche]);
        $ancien = $st->fetchColumn();
        return function () use ($idFiche, $ancien) {
            if ($ancien !== false) {
                $this->db->prepare("UPDATE t_main_data SET deja_assigner = ? WHERE id_ = ?")->execute([$ancien, $idFiche]);
            }
        };
    }

    /**
     * Défait, dans l'ordre inverse, les écritures MyISAM déjà faites (le rollBack ne les couvre pas).
     * Retourne un complément de message si une annulation elle-même échoue (rare ; journalisé).
     */
    private function compenser(array $annulations, string $contexte): string
    {
        $echecs = [];
        foreach (array_reverse($annulations) as $annuler) {
            try {
                $annuler();
            } catch (\Throwable $e) {
                $echecs[] = $e->getMessage();
            }
        }
        if (!$echecs) {
            return '';
        }
        $this->audit('Compteur disparu : annulation incomplète', "$contexte — " . implode(' | ', $echecs), 'ECHEC');
        return ' (ATTENTION : retour arrière incomplet, relancer une analyse pour contrôler ce compteur)';
    }

    public function ignorer(array $ids, string $motif): array
    {
        return $this->avecExceptions(function () use ($ids, $motif) {
            $out = ['ok' => 0, 'refus' => []];
            $motif = trim($motif);
            if ($motif === '') {
                $out['refus'][] = ['compteur' => '—', 'message' => 'Un motif est obligatoire pour ignorer'];
                return $out;
            }
            foreach ($this->charger($ids) as $c) {
                if ($c['statut'] !== self::S_A_TRAITER) {
                    $out['refus'][] = ['compteur' => $c['compteur'] ?: $c['id_fiche'], 'message' => 'Déjà traité'];
                    continue;
                }
                $this->marquer((int)$c['id'], self::S_IGNORE, 'Ignoré : ' . $motif);
                $out['ok']++;
            }
            if ($out['ok']) {
                $this->audit('Compteurs disparus ignorés', "nombre={$out['ok']} motif=$motif");
            }
            return $out;
        });
    }

    /** Remet des cas ignorés dans « À traiter ». */
    public function rouvrir(array $ids): array
    {
        return $this->avecExceptions(function () use ($ids) {
            $out = ['ok' => 0, 'refus' => []];
            foreach ($this->charger($ids) as $c) {
                if ($c['statut'] !== self::S_IGNORE) {
                    $out['refus'][] = ['compteur' => $c['compteur'] ?: $c['id_fiche'], 'message' => 'Seuls les cas ignorés peuvent être remis à traiter'];
                    continue;
                }
                $this->db->prepare("UPDATE t_compteur_disparu SET statut = 'A_TRAITER', date_traitement = NULL, traite_par = NULL,
                        traite_par_nom = NULL, action_detail = CONCAT('Remis à traiter (était : ', COALESCE(action_detail, ''), ')') WHERE id = ?")
                    ->execute([$c['id']]);
                $out['ok']++;
            }
            return $out;
        });
    }

    /** Revérifie des cas après correction des fiches : ceux qui ne sont plus disparus sont résolus. */
    public function reverifier(array $ids): array
    {
        return $this->avecExceptions(function () use ($ids) {
            $out = ['ok' => 0, 'refus' => [], 'toujours' => 0];
            $maj = $this->db->prepare("UPDATE t_compteur_disparu SET raisons = ?, reassignable = ?, date_verification = NOW() WHERE id = ?");
            foreach ($this->charger($ids) as $c) {
                if ($c['statut'] !== self::S_A_TRAITER) {
                    continue;
                }
                $raisons = $this->etatActuel($c);
                if ($raisons === null) {
                    $this->marquer((int)$c['id'], self::S_RESOLU, 'Revérifié : la fiche a été corrigée, le compteur est de nouveau visible');
                    $out['ok']++;
                } else {
                    $maj->execute([implode(',', $raisons), self::estReassignable($raisons) ? 1 : 0, $c['id']]);
                    $out['toujours']++;
                }
            }
            return $out;
        });
    }

    // ------------------------------------------------------------------

    private function nouvelId(): string
    {
        $st = $this->db->prepare("SELECT 1 FROM t_param_assignation WHERE id_assign = ?");
        do {
            $id = md5(uniqid((string)mt_rand(), true));
            $st->execute([$id]);
        } while ($st->fetchColumn());
        return $id;
    }

    private function audit(string $action, string $cible, string $statut = 'OK'): void
    {
        if (class_exists('AuditActivite')) {
            AuditActivite::log($this->db, [
                'code_utilisateur' => $this->user->code_utilisateur ?? null,
                'nom_utilisateur' => $this->user->nom_utilisateur ?? null,
                'nom_complet' => $this->user->nom_complet ?? null,
                'categorie' => 'ASSIGNATION',
                'action' => $action,
                'cible' => $cible,
                'statut' => $statut,
            ]);
        }
    }
}
