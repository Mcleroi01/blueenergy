<?php

/**
 * Import Excel d'assignation de CONTRÔLE en masse.
 *
 * Remplace la logique de extractionCompteurControlXLS() :
 *  - numéro de compteur normalisé (avec / sans zéro)          -> CompteurNumero
 *  - compteur DÉCLASSÉ (remplacé) détecté et expliqué
 *  - aucune ligne "réussie" sans assignation réellement écrite (transaction)
 *  - aucune assignation invisible (autre site, fiche incomplète)
 *  - un résultat par ligne (ligne Excel, code, message)
 *  - journal d'audit (t_audit_import / t_audit_import_ligne) si les tables existent
 */
class ImportAssignationControle
{
    const TYPE_CONTROLE = '1';

    // Codes de résultat (repris dans le module Audit)
    const OK = 'OK';
    const ERR_FORMAT = 'FORMAT_INVALIDE';
    const ERR_CONTROLEUR_VIDE = 'CONTROLEUR_MANQUANT';
    const ERR_CONTROLEUR_INCONNU = 'CONTROLEUR_INCONNU';
    const ERR_CONTROLEUR_AMBIGU = 'CONTROLEUR_AMBIGU';
    const ERR_NON_TROUVE = 'NON_TROUVE';
    const ERR_STOCK = 'EN_STOCK_NON_INSTALLE';
    const ERR_NON_INSTALLE = 'FICHE_NON_INSTALLEE';
    const ERR_FICHE_ANNULEE = 'FICHE_ANNULEE';
    const ERR_DECLASSE = 'COMPTEUR_DECLASSE';
    const ERR_DOUBLON_FICHES = 'DOUBLON_ZERO_SANS_ZERO';
    const ERR_FICHE_INCOMPLETE = 'FICHE_INCOMPLETE';
    const ERR_SITE = 'SITE_DIFFERENT';
    const ERR_ECRITURE = 'ECHEC_ECRITURE';
    const WARN_DEJA_ASSIGNE = 'DEJA_ASSIGNE';
    const WARN_DOUBLON_FICHIER = 'DOUBLON_FICHIER';

    private PDO $db;
    private $user;
    private array $usersParNom = [];
    private ?string $importId = null;
    private bool $auditDispo = false;

    public function __construct(PDO $db, $user)
    {
        $this->db = $db;
        $this->user = $user;
    }

    /**
     * @param string $filePath  fichier Excel déjà déposé sur le serveur
     * @param string $nomFichier nom d'origine (pour l'audit)
     */
    public function importer(string $filePath, string $nomFichier): array
    {
        $ancienMode = $this->db->getAttribute(PDO::ATTR_ERRMODE);
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $res = [
            'error_list' => [],
            'assigned_list' => [],
            'nbre_success' => 0,
            'nbre_error' => 0,
            'nbre_warning' => 0,
            'nbre_lignes' => 0,
            'par_code' => [],
        ];

        try {
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath)->getSheet(0);
            $this->chargerUtilisateurs();
            $this->ouvrirAudit($nomFichier);

            $fichesVues = [];
            $maxRow = $sheet->getHighestDataRow();
            for ($ligne = 1; $ligne <= $maxRow; $ligne++) {
                $brut = $sheet->getCell('A' . $ligne)->getValue();
                $nomCtl = trim((string)$sheet->getCell('B' . $ligne)->getValue());
                $brutTxt = trim(is_float($brut) ? sprintf('%.0f', $brut) : (string)$brut);

                if ($brutTxt === '' && $nomCtl === '') {
                    continue; // ligne vide
                }
                if (!preg_match('/\d/', $brutTxt)) {
                    continue; // entête
                }
                $res['nbre_lignes']++;
                $r = $this->traiterLigne($brut, $nomCtl, $fichesVues);
                $r['ligne'] = $ligne;
                $r['compteur'] = $r['compteur'] ?? $brutTxt;
                $r['valeur_fichier'] = $brutTxt;
                $r['controleur'] = $nomCtl;

                $res['par_code'][$r['code']] = ($res['par_code'][$r['code']] ?? 0) + 1;
                if ($r['code'] === self::OK) {
                    $res['nbre_success']++;
                    $fichesVues[$r['id_fiche']] = $ligne;
                    $res['assigned_list'][] = [
                        'ligne' => $ligne,
                        'compteur' => $r['compteur'],
                        'controleur' => $r['controleur_nom'],
                        'id_fiche' => $r['id_fiche'],
                        'id_assign' => $r['id_assign'],
                    ];
                } else {
                    if ($r['type'] === 'warning') {
                        $res['nbre_warning']++;
                    }
                    $res['nbre_error']++;
                    $res['error_list'][] = [
                        'ligne' => $ligne,
                        'compteur' => $r['compteur'],
                        'controleur' => $nomCtl,
                        'code' => $r['code'],
                        'error_type' => $r['type'],
                        'error_message' => $r['message'],
                    ];
                }
                $this->journaliserLigne($ligne, $brutTxt, $nomCtl, $r);
            }
            $this->fermerAudit($res, 'TERMINE');
        } catch (\Throwable $e) {
            $this->fermerAudit($res, 'ECHEC: ' . $e->getMessage());
            $res['error'] = 1;
            $res['message'] = "Import interrompu : " . $e->getMessage();
        } finally {
            $this->db->setAttribute(PDO::ATTR_ERRMODE, $ancienMode);
        }

        $res['import_id'] = $this->importId;
        $res['audit_disponible'] = $this->auditDispo;
        return $res;
    }

    // ------------------------------------------------------------------
    // Une ligne
    // ------------------------------------------------------------------
    private function traiterLigne($brut, string $nomCtl, array $fichesVues): array
    {
        $variantes = CompteurNumero::variantes($brut);
        $numNorm = CompteurNumero::normaliser($brut);
        if (!$variantes) {
            return $this->err(self::ERR_FORMAT, "Numéro de compteur invalide", $numNorm);
        }
        if ($nomCtl === '') {
            return $this->err(self::ERR_CONTROLEUR_VIDE, "Nom du contrôleur manquant (colonne B)", $numNorm);
        }

        $ctl = $this->trouverControleur($nomCtl);
        if (isset($ctl['erreur'])) {
            return $this->err($ctl['code'], $ctl['erreur'], $numNorm);
        }

        $cpt = $this->rechercherCompteur($variantes);
        if (isset($cpt['erreur'])) {
            return $this->err($cpt['code'], $cpt['erreur'], $cpt['numero'] ?? $numNorm, $cpt['type'] ?? 'error');
        }
        $fiche = $cpt['fiche'];
        $numero = $fiche['num_compteur_actuel'] ?: $numNorm;

        if (isset($fichesVues[$fiche['id_']])) {
            return $this->err(self::WARN_DOUBLON_FICHIER, "Doublon dans le fichier : déjà assigné à la ligne " . $fichesVues[$fiche['id_']], $numero, 'warning');
        }

        // Site : la liste d'assignation n'affiche que les fiches du site de l'utilisateur.
        $siteFiche = (string)($fiche['ref_site_identif'] ?? '');
        $siteCtl = (string)($ctl['site_id'] ?? '');
        if ($siteFiche !== '' && $siteCtl !== '' && $siteFiche !== $siteCtl) {
            return $this->err(self::ERR_SITE, "Fiche du site « $siteFiche » mais contrôleur du site « $siteCtl » : l'assignation serait invisible", $numero);
        }

        $deja = $this->assignationValide($fiche['id_']);
        if ($deja) {
            $msg = "Déjà une assignation valide (" . $this->libelleType($deja['type_assignation'])
                . ($deja['nom_technicien'] ? ", " . $deja['nom_technicien'] : '')
                . ($deja['datesys'] ? ", du " . date('d/m/Y', strtotime($deja['datesys'])) : '') . ")";
            return $this->err(self::WARN_DEJA_ASSIGNE, $msg, $numero, 'warning');
        }

        // Écriture : tout ou rien.
        // t_param_assignation / t_main_data sont en MyISAM : le rollBack n'annule rien sur ces tables,
        // donc si la mise à jour du marqueur échoue on supprime explicitement l'assignation créée.
        $idAssign = null;
        $insere = false;
        try {
            $this->db->beginTransaction();
            $idAssign = $this->nouvelId();
            $st = $this->db->prepare("INSERT INTO t_param_assignation (id_assign, id_organe, id_fiche_identif, datesys, n_user_create, type_assignation, id_chef_operation, id_controleur_quality, id_technicien) VALUES (:id_assign, :id_organe, :id_fiche_identif, :datesys, :n_user_create, :type_assignation, :id_chef_operation, :id_controleur_quality, :id_technicien)");
            $st->execute([
                ':id_assign' => $idAssign,
                ':id_organe' => $ctl['id_organisme'],
                ':id_fiche_identif' => $fiche['id_'],
                ':datesys' => date('Y-m-d H:i:s'),
                ':n_user_create' => $this->user->code_utilisateur,
                ':type_assignation' => self::TYPE_CONTROLE,
                ':id_chef_operation' => $ctl['chef_equipe_id'],
                ':id_controleur_quality' => '',
                ':id_technicien' => $ctl['code_utilisateur'],
            ]);
            $insere = true;
            $up = $this->db->prepare("UPDATE t_main_data SET deja_assigner = 1 WHERE id_ = :id_");
            $up->execute([':id_' => $fiche['id_']]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $message = $this->messageEcriture($e, $ctl);
            if ($insere) {
                try {
                    $this->db->prepare("DELETE FROM t_param_assignation WHERE id_assign = ?")->execute([$idAssign]);
                } catch (\Throwable $e2) {
                    $message .= " (ATTENTION : l'assignation $idAssign a été créée alors que l'import a échoué : "
                        . "la vérifier ou l'annuler dans la liste des assignations)";
                }
            }
            return $this->err(self::ERR_ECRITURE, $message, $numero);
        }

        return [
            'code' => self::OK,
            'type' => 'success',
            'message' => 'Assigné',
            'compteur' => $numero,
            'id_fiche' => $fiche['id_'],
            'id_assign' => $idAssign,
            'controleur_nom' => $ctl['nom_complet'],
        ];
    }

    private function err(string $code, string $message, string $compteur, string $type = 'error'): array
    {
        return ['code' => $code, 'type' => $type, 'message' => $message, 'compteur' => $compteur];
    }

    private function messageEcriture(\Throwable $e, array $ctl): string
    {
        $m = $e->getMessage();
        if (stripos($m, 'cannot be null') !== false || stripos($m, "doesn't have a default") !== false) {
            if (empty($ctl['id_organisme'])) {
                return "Le contrôleur « {$ctl['nom_complet']} » n'a pas d'organisme/équipe : compléter sa fiche utilisateur";
            }
            if (empty($ctl['chef_equipe_id'])) {
                return "Le contrôleur « {$ctl['nom_complet']} » n'a pas de chef d'équipe : compléter sa fiche utilisateur";
            }
        }
        return "Échec d'enregistrement : " . $m;
    }

    // ------------------------------------------------------------------
    // Recherche du compteur
    // ------------------------------------------------------------------
    private function in(array $vals, string $prefix, array &$params): string
    {
        $ph = [];
        foreach (array_values($vals) as $i => $v) {
            $k = ':' . $prefix . $i;
            $ph[] = $k;
            $params[$k] = $v;
        }
        return implode(',', $ph);
    }

    public function rechercherCompteur(array $variantes): array
    {
        $p = [];
        $in = $this->in($variantes, 'v', $p);

        // 1. Fiches dont c'est le compteur actuel (toutes écritures du numéro)
        $st = $this->db->prepare("SELECT md.id_, md.num_compteur_actuel, md.est_installer, md.annule, md.ref_site_identif,
                md.client_id, md.cvs_id, ic.id AS client_ok, pc.`code` AS cvs_ok
            FROM t_main_data md
            LEFT JOIN t_param_identite ic ON ic.id = md.client_id
            LEFT JOIN t_param_cvs pc ON pc.`code` = md.cvs_id
            WHERE md.num_compteur_actuel IN ($in)");
        $st->execute($p);
        $fiches = $st->fetchAll(PDO::FETCH_ASSOC);

        $actives = array_values(array_filter($fiches, fn($f) => (string)$f['annule'] === '0' && (string)$f['est_installer'] === '1'));
        if (count($actives) > 1) {
            $nums = implode(' / ', array_unique(array_column($actives, 'num_compteur_actuel')));
            return ['code' => self::ERR_DOUBLON_FICHES, 'erreur' => "Compteur présent sur " . count($actives) . " fiches actives ($nums) : doublon à corriger avant assignation", 'numero' => $actives[0]['num_compteur_actuel']];
        }
        if (count($actives) === 1) {
            return $this->ficheUtilisable($actives[0]);
        }

        // 2. Compteur DÉCLASSÉ : il a été remplacé sur une fiche
        $p2 = [];
        $in2 = $this->in($variantes, 'r', $p2);
        $st = $this->db->prepare("SELECT li.numero_compteur, li.ref_identific, li.date_installation
            FROM t_log_installation li
            WHERE li.num_serie_cpteur_replaced IN ($in2) AND li.annule = 0 AND li.is_draft_install = 0
            ORDER BY li.date_installation DESC LIMIT 1");
        $st->execute($p2);
        if ($rep = $st->fetch(PDO::FETCH_ASSOC)) {
            $date = $rep['date_installation'] ? ' le ' . date('d/m/Y', strtotime($rep['date_installation'])) : '';
            return ['code' => self::ERR_DECLASSE, 'erreur' => "Compteur DÉCLASSÉ : remplacé par {$rep['numero_compteur']}$date. Assignez le compteur actuel {$rep['numero_compteur']}"];
        }

        // 3. Dernière installation active de ce compteur (fiche pas à jour)
        $p3 = [];
        $in3 = $this->in($variantes, 'i', $p3);
        $st = $this->db->prepare("SELECT li.ref_identific, li.numero_compteur
            FROM t_log_installation li
            WHERE li.numero_compteur IN ($in3) AND li.annule = 0 AND li.is_draft_install = 0
            ORDER BY li.date_installation DESC LIMIT 1");
        $st->execute($p3);
        if ($inst = $st->fetch(PDO::FETCH_ASSOC)) {
            $st = $this->db->prepare("SELECT md.id_, md.num_compteur_actuel, md.est_installer, md.annule, md.ref_site_identif,
                    md.client_id, md.cvs_id, ic.id AS client_ok, pc.`code` AS cvs_ok
                FROM t_main_data md
                LEFT JOIN t_param_identite ic ON ic.id = md.client_id
                LEFT JOIN t_param_cvs pc ON pc.`code` = md.cvs_id
                WHERE md.id_ = :id");
            $st->execute([':id' => $inst['ref_identific']]);
            $f = $st->fetch(PDO::FETCH_ASSOC);
            if ($f && (string)$f['annule'] === '0') {
                $actuel = (string)$f['num_compteur_actuel'];
                if ($actuel !== '' && !CompteurNumero::identiques($actuel, $inst['numero_compteur'])) {
                    return ['code' => self::ERR_DECLASSE, 'erreur' => "Compteur DÉCLASSÉ : la fiche porte maintenant le compteur $actuel. Assignez le compteur actuel $actuel", 'numero' => $inst['numero_compteur']];
                }
                $f['num_compteur_actuel'] = $inst['numero_compteur'];
                return $this->ficheUtilisable($f);
            }
        }

        // 4. Explications des refus
        foreach ($fiches as $f) {
            if ((string)$f['annule'] !== '0') {
                return ['code' => self::ERR_FICHE_ANNULEE, 'erreur' => "La fiche de ce compteur est annulée", 'numero' => $f['num_compteur_actuel']];
            }
        }
        foreach ($fiches as $f) {
            return ['code' => self::ERR_NON_INSTALLE, 'erreur' => "Fiche trouvée mais compteur non installé", 'numero' => $f['num_compteur_actuel']];
        }
        $p5 = [];
        $in5 = $this->in($variantes, 'a', $p5);
        $st = $this->db->prepare("SELECT numero_compteur FROM t_log_installation WHERE numero_compteur IN ($in5) AND annule = 1 LIMIT 1");
        $st->execute($p5);
        if ($a = $st->fetch(PDO::FETCH_ASSOC)) {
            return ['code' => self::ERR_NON_INSTALLE, 'erreur' => "L'installation de ce compteur a été annulée : il n'est plus sur aucune fiche", 'numero' => $a['numero_compteur']];
        }
        $p4 = [];
        $in4 = $this->in($variantes, 's', $p4);
        $st = $this->db->prepare("SELECT serial_number FROM t_param_liste_compteurs WHERE serial_number IN ($in4) LIMIT 1");
        $st->execute($p4);
        if ($s = $st->fetch(PDO::FETCH_ASSOC)) {
            return ['code' => self::ERR_STOCK, 'erreur' => "Compteur connu en stock mais jamais installé sur une fiche", 'numero' => $s['serial_number']];
        }
        return ['code' => self::ERR_NON_TROUVE, 'erreur' => "Compteur introuvable (ni fiche, ni installation, ni stock)"];
    }

    private function ficheUtilisable(array $f): array
    {
        // La liste d'assignation fait un INNER JOIN client + CVS : sans eux, l'assignation serait invisible
        if (empty($f['client_ok'])) {
            return ['code' => self::ERR_FICHE_INCOMPLETE, 'erreur' => "Fiche incomplète : client introuvable (corriger la fiche avant d'assigner)", 'numero' => $f['num_compteur_actuel']];
        }
        if (empty($f['cvs_ok'])) {
            return ['code' => self::ERR_FICHE_INCOMPLETE, 'erreur' => "Fiche incomplète : CVS introuvable (corriger la fiche avant d'assigner)", 'numero' => $f['num_compteur_actuel']];
        }
        return ['fiche' => $f];
    }

    private function assignationValide(string $idFiche)
    {
        $st = $this->db->prepare("SELECT a.type_assignation, a.datesys, u.nom_complet AS nom_technicien
            FROM t_param_assignation a
            LEFT JOIN t_utilisateurs u ON u.code_utilisateur = a.id_technicien
            WHERE a.id_fiche_identif = :f AND a.is_valid = 1 AND COALESCE(a.annule, 0) = 0
            LIMIT 1");
        $st->execute([':f' => $idFiche]);
        return $st->fetch(PDO::FETCH_ASSOC);
    }

    private function libelleType($t): string
    {
        return ['1' => 'Contrôle', '2' => 'Installation', '3' => 'Remplacement'][(string)$t] ?? ('type ' . $t);
    }

    // ------------------------------------------------------------------
    // Contrôleur : tolère casse, accents et espaces multiples ; accepte le login
    // ------------------------------------------------------------------
    public static function cleNom(string $s): string
    {
        $s = trim(strip_tags((string)$s));
        if (class_exists('Transliterator')) {
            $t = \Transliterator::create('Any-Latin; Latin-ASCII');
            if ($t) {
                $s = $t->transliterate($s);
            }
        }
        $s = mb_strtolower($s, 'UTF-8');
        return preg_replace('/\s+/', ' ', $s);
    }

    private function chargerUtilisateurs(): void
    {
        $st = $this->db->query("SELECT code_utilisateur, nom_utilisateur, nom_complet, site_id, chef_equipe_id, id_organisme FROM t_utilisateurs");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $u) {
            foreach (array_unique([self::cleNom((string)$u['nom_complet']), self::cleNom((string)$u['nom_utilisateur'])]) as $k) {
                if ($k !== '') {
                    $this->usersParNom[$k][$u['code_utilisateur']] = $u;
                }
            }
        }
    }

    private function trouverControleur(string $nom): array
    {
        $k = self::cleNom($nom);
        $c = $this->usersParNom[$k] ?? [];
        if (count($c) === 1) {
            return reset($c);
        }
        if (count($c) > 1) {
            return ['code' => self::ERR_CONTROLEUR_AMBIGU, 'erreur' => "Plusieurs utilisateurs s'appellent « $nom » : utiliser le login à la place du nom"];
        }
        return ['code' => self::ERR_CONTROLEUR_INCONNU, 'erreur' => "Contrôleur « $nom » non reconnu par le système"];
    }

    private function nouvelId(): string
    {
        $st = $this->db->prepare("SELECT 1 FROM t_param_assignation WHERE id_assign = ?");
        do {
            $id = md5(uniqid((string)mt_rand(), true));
            $st->execute([$id]);
        } while ($st->fetchColumn());
        return $id;
    }

    // ------------------------------------------------------------------
    // Journal d'audit (facultatif : l'import marche sans les tables)
    // ------------------------------------------------------------------
    private function ouvrirAudit(string $nomFichier): void
    {
        try {
            $this->importId = md5(uniqid((string)mt_rand(), true));
            $st = $this->db->prepare("INSERT INTO t_audit_import (id_import, type_import, nom_fichier, n_user_create, date_debut, statut) VALUES (?, 'ASSIGNATION_CONTROLE', ?, ?, NOW(), 'EN_COURS')");
            $st->execute([$this->importId, $nomFichier, $this->user->code_utilisateur]);
            $this->auditDispo = true;
        } catch (\Throwable $e) {
            $this->importId = null;
            $this->auditDispo = false;
        }
    }

    private function journaliserLigne(int $ligne, string $brut, string $ctl, array $r): void
    {
        if (!$this->auditDispo) {
            return;
        }
        try {
            $st = $this->db->prepare("INSERT INTO t_audit_import_ligne (id_import, num_ligne, valeur_fichier, compteur_normalise, controleur, statut, code_resultat, message, id_fiche, id_assign) VALUES (?,?,?,?,?,?,?,?,?,?)");
            $st->execute([$this->importId, $ligne, mb_substr($brut, 0, 50), mb_substr((string)$r['compteur'], 0, 50), mb_substr($ctl, 0, 200),
                $r['type'], $r['code'], mb_substr($r['message'], 0, 500), $r['id_fiche'] ?? null, $r['id_assign'] ?? null]);
        } catch (\Throwable $e) {
            // l'audit ne doit jamais bloquer l'import
        }
    }

    private function fermerAudit(array $res, string $statut): void
    {
        if (!$this->auditDispo) {
            return;
        }
        try {
            $st = $this->db->prepare("UPDATE t_audit_import SET date_fin = NOW(), nb_lignes = ?, nb_succes = ?, nb_erreurs = ?, nb_avertissements = ?, statut = ? WHERE id_import = ?");
            $st->execute([$res['nbre_lignes'], $res['nbre_success'], $res['nbre_error'] - $res['nbre_warning'], $res['nbre_warning'], mb_substr($statut, 0, 250), $this->importId]);
        } catch (\Throwable $e) {
        }
    }
}
