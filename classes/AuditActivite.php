<?php

/**
 * Journal d'activité général de la plateforme.
 *
 * Enregistre les connexions et les actions sensibles dans t_audit_activite.
 * Entièrement défensif : si la table n'existe pas ou qu'une erreur survient,
 * l'enregistrement est ignoré silencieusement — il ne doit JAMAIS interrompre
 * l'action métier en cours.
 *
 * Table créée par db/migrations/2026_12_03_audit_activite.sql
 */
class AuditActivite
{
    /**
     * Liste blanche des actions du contrôleur à journaliser.
     * view (= $_REQUEST['view'])  =>  [categorie, libellé]
     * Tout ce qui n'est pas listé ici (recherches, get_*, écrans) est ignoré.
     */
    private static $actions = [
        // Utilisateurs
        'create_user'            => ['UTILISATEUR', 'Création d\'un utilisateur'],
        'edit_user'              => ['UTILISATEUR', 'Modification d\'un utilisateur'],
        'delete_user'            => ['SUPPRESSION', 'Suppression d\'un utilisateur'],
        'reset_user'             => ['UTILISATEUR', 'Réinitialisation du mot de passe'],
        'update_pwd'             => ['UTILISATEUR', 'Changement de mot de passe'],
        // Groupes / droits
        'create_group_user'      => ['GROUPE', 'Création d\'un groupe'],
        'edit_group_user'        => ['GROUPE', 'Modification d\'un groupe'],
        'delete_group_user'      => ['SUPPRESSION', 'Suppression d\'un groupe'],
        'grant_law'              => ['GROUPE', 'Modification des droits d\'un groupe'],
        // Assignations / validations
        'create_control_approve' => ['VALIDATION', 'Validation d\'un contrôle'],
        'create_install_approve' => ['VALIDATION', 'Validation d\'une installation'],
        'create_install_cloture' => ['VALIDATION', 'Clôture d\'une installation'],
        'create_refus_control'   => ['CONTROLE', 'Refus d\'un contrôle'],
        'create_refus_install'   => ['INSTALLATION', 'Refus d\'une installation'],
        'assign_ticket'          => ['ASSIGNATION', 'Assignation d\'un ticket'],
        // Installations / clients
        'create_install'         => ['INSTALLATION', 'Création d\'une installation'],
        'edit_install'           => ['INSTALLATION', 'Modification d\'une installation'],
        'create_customer_deactive' => ['CLIENT', 'Désactivation d\'un client'],
        // Suppressions
        'delete_menage'          => ['SUPPRESSION', 'Suppression d\'un ménage'],
        'delete_customer'        => ['SUPPRESSION', 'Suppression d\'un client'],
        'delete_control'         => ['SUPPRESSION', 'Suppression d\'un contrôle'],
        'delete_install'         => ['SUPPRESSION', 'Suppression d\'une installation'],
        'delete_site'            => ['SUPPRESSION', 'Suppression d\'un site'],
        'delete_avistechnique'   => ['SUPPRESSION', 'Suppression d\'un avis technique'],
        // Paramètres de base
        'create_site'            => ['PARAM', 'Création d\'un site'],
        'edit_site'              => ['PARAM', 'Modification d\'un site'],
        'create_article'         => ['PARAM', 'Création d\'un article'],
        'edit_article'           => ['PARAM', 'Modification d\'un article'],
    ];

    /** Champs POST/GET couramment porteurs de l'élément visé (pour « cible »). */
    private static $cibleKeys = [
        'code_utilisateur', 'nom_utilisateur', 'id_group', 'intitule',
        'id_install', 'id_control', 'id_customer', 'id_menage', 'id_site',
        'id', 'ref', 'compteur', 'num_compteur',
    ];

    /** Événement en attente, écrit en fin de requête avec son vrai résultat. */
    private static $enAttente = null;
    /** Début de la réponse envoyée au navigateur (pour lire error/message). */
    private static $sortie = '';
    private static $obNiveau = 0;
    private const SORTIE_MAX = 16384;
    /** Purge automatique : 1 chance sur N à chaque écriture, par lots bornés. */
    private const PURGE_FREQUENCE = 500;
    private const PURGE_LOT = 5000;
    private const PURGE_LOT_IMPORTS = 200;

    /**
     * Point d'entrée central appelé dans controller.php avant le switch.
     * Journalise uniquement si $view est une action de la liste blanche.
     *
     * L'écriture est différée à la fin de la requête : le statut (OK / ECHEC /
     * REFUSE) est déduit de la réponse réellement produite par l'action
     * (JSON {"error":..,"message":..}, redirection, erreur fatale).
     */
    public static function capture($db, $utilisateur, string $view, array $req): void
    {
        if (!isset(self::$actions[$view]) || self::$enAttente !== null) {
            return;
        }
        [$categorie, $libelle] = self::$actions[$view];
        $cible = '';
        foreach (self::$cibleKeys as $k) {
            if (isset($req[$k]) && is_scalar($req[$k]) && trim((string)$req[$k]) !== '') {
                $cible = $k . '=' . (string)$req[$k];
                break;
            }
        }
        // Copie immédiate : le contrôleur réutilise $utilisateur (create_user, edit_user…)
        // et écrase ses propriétés pendant l'action.
        self::$enAttente = [
            'db'    => $db,
            'ligne' => [
                'code_utilisateur' => $utilisateur->code_utilisateur ?? null,
                'nom_utilisateur'  => $utilisateur->nom_utilisateur ?? null,
                'nom_complet'      => $utilisateur->nom_complet ?? null,
                'categorie'        => $categorie,
                'action'           => $libelle,
                'cible'            => $cible,
            ],
        ];

        // Tampon transparent : la sortie part normalement, on en garde juste le début.
        if (ob_start([self::class, 'tampon'])) {
            self::$obNiveau = ob_get_level();
        }
        register_shutdown_function([self::class, 'finaliser']);
    }

    /** Callback de tampon de sortie : mémorise le début de la réponse, la renvoie intacte. */
    public static function tampon($buffer, $phase = 0)
    {
        if ($phase & PHP_OUTPUT_HANDLER_CLEAN) {
            // ob_clean()/ob_end_clean() : ce contenu est jeté, il ne fait pas partie de la réponse.
            self::$sortie = '';
            return $buffer;
        }
        if (strlen(self::$sortie) < self::SORTIE_MAX) {
            self::$sortie .= substr((string)$buffer, 0, self::SORTIE_MAX - strlen(self::$sortie));
        }
        return $buffer;
    }

    /** Fonction d'arrêt : détermine le résultat réel de l'action puis écrit la ligne. */
    public static function finaliser(): void
    {
        $e = self::$enAttente;
        self::$enAttente = null;
        if ($e === null) {
            return;
        }
        try {
            // Vide notre tampon (et ceux ouverts au-dessus) pour capter toute la sortie.
            if (self::$obNiveau > 0) {
                while (ob_get_level() >= self::$obNiveau) {
                    if (!@ob_end_flush()) {
                        break;
                    }
                }
            }
            [$statut, $detail] = self::resultat();
            if ($statut === null) {
                return; // aucune action exécutée (simple affichage GET sans données)
            }
            $ligne = $e['ligne'];
            $ligne['statut'] = $statut;
            if ($detail !== '') {
                $ligne['action'] = $ligne['action'] . ' — ' . $detail;
            }
            self::log($e['db'], $ligne);
        } catch (\Throwable $ex) {
            // jamais bloquant
        }
    }

    /**
     * Déduit [statut, détail] de la fin de requête.
     * statut : OK | ECHEC | REFUSE | INDETERMINE, ou null si rien n'a été fait.
     */
    private static function resultat(): array
    {
        $err = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            return ['ECHEC', 'erreur serveur'];
        }

        $sortie = trim(preg_replace('/^\xEF\xBB\xBF/', '', self::$sortie));
        $json = self::extraireJson($sortie);
        if (is_array($json)) {
            $message = isset($json['message']) && is_scalar($json['message']) ? trim(strip_tags((string)$json['message'])) : '';
            if (array_key_exists('error', $json)) {
                $e = $json['error'];
                $enErreur = !($e === 0 || $e === false || $e === null || $e === '0' || $e === '' || $e === 'false');
                if ($enErreur) {
                    if (stripos($message, 'Droit non attribu') !== false) {
                        return ['REFUSE', 'droit non attribué'];
                    }
                    return ['ECHEC', $message];
                }
                return ['OK', ''];
            }
            if (array_key_exists('success', $json)) {
                return $json['success'] ? ['OK', ''] : ['ECHEC', $message];
            }
        }

        $code = http_response_code();
        if (is_int($code) && $code >= 400) {
            return ['ECHEC', 'HTTP ' . $code];
        }
        foreach (headers_list() as $h) {
            if (stripos($h, 'Location:') === 0) {
                return ['OK', '']; // ex. grant_law : redirection après enregistrement
            }
        }
        if ($sortie === '' && empty($_POST) && empty($_FILES)) {
            return [null, '']; // l'action n'a rien reçu, rien n'a été fait
        }
        return ['INDETERMINE', ''];
    }

    /** Décode la réponse JSON, même précédée d'avertissements/espaces parasites. */
    private static function extraireJson(string $s)
    {
        if ($s === '') {
            return null;
        }
        $j = json_decode($s, true);
        if (is_array($j)) {
            return $j;
        }
        $deb = strpos($s, '{');
        $fin = strrpos($s, '}');
        if ($deb !== false && $fin !== false && $fin > $deb) {
            $j = json_decode(substr($s, $deb, $fin - $deb + 1), true);
            if (is_array($j)) {
                return $j;
            }
        }
        return null;
    }

    /** Connexion réussie. */
    public static function connexion($db, $utilisateur): void
    {
        self::log($db, [
            'code_utilisateur' => $utilisateur->code_utilisateur ?? null,
            'nom_utilisateur'  => $utilisateur->nom_utilisateur ?? null,
            'nom_complet'      => $utilisateur->nom_complet ?? null,
            'categorie'        => 'CONNEXION',
            'action'           => 'Connexion',
            'statut'           => 'OK',
        ]);
    }

    /** Tentative de connexion échouée (mot de passe, compte inactif, inconnu). */
    public static function echecConnexion($db, string $login, string $raison): void
    {
        self::log($db, [
            'nom_utilisateur' => $login,
            'categorie'       => 'ECHEC_CONNEXION',
            'action'          => 'Échec de connexion : ' . $raison,
            'statut'          => 'ECHEC',
        ]);
    }

    /** Déconnexion explicite. */
    public static function deconnexion($db, $code_utilisateur, $nom_utilisateur = null): void
    {
        self::log($db, [
            'code_utilisateur' => $code_utilisateur,
            'nom_utilisateur'  => $nom_utilisateur,
            'categorie'        => 'DECONNEXION',
            'action'           => 'Déconnexion',
            'statut'           => 'OK',
        ]);
    }

    /**
     * Écriture défensive d'une ligne. N'interrompt jamais l'appelant.
     */
    public static function log($db, array $e): void
    {
        if (!($db instanceof PDO)) {
            return;
        }
        $ancienMode = null;
        try {
            $ancienMode = $db->getAttribute(PDO::ATTR_ERRMODE);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $st = $db->prepare(
                "INSERT INTO t_audit_activite
                 (date_evt, code_utilisateur, nom_utilisateur, nom_complet, categorie, action, cible, statut, ip, user_agent)
                 VALUES (NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $st->execute([
                self::cut($e['code_utilisateur'] ?? null, 60),
                self::cut($e['nom_utilisateur'] ?? null, 60),
                self::cut($e['nom_complet'] ?? null, 255),
                self::cut($e['categorie'] ?? 'AUTRE', 30),
                self::cut($e['action'] ?? '', 100),
                self::cut($e['cible'] ?? null, 255),
                self::cut($e['statut'] ?? 'OK', 20),
                self::cut($_SERVER['REMOTE_ADDR'] ?? null, 45),
                self::cut($_SERVER['HTTP_USER_AGENT'] ?? null, 255),
            ]);
            // Purge occasionnelle (≈ 1 écriture sur 500) : garde les journaux à taille stable sans tâche planifiée.
            if (mt_rand(1, self::PURGE_FREQUENCE) === 1) {
                self::purger($db);
            }
        } catch (\Throwable $ex) {
            // Table absente ou autre souci : on ignore, l'action métier continue.
        } finally {
            if ($ancienMode !== null) {
                try {
                    $db->setAttribute(PDO::ATTR_ERRMODE, $ancienMode);
                } catch (\Throwable $ignore) {
                }
            }
        }
    }

    /**
     * Supprime les entrées plus anciennes que la durée de conservation, par petits lots
     * pour ne jamais bloquer le serveur (au plus PURGE_LOT lignes d'activité et
     * PURGE_LOT_IMPORTS imports par appel ; les appels suivants terminent le travail).
     * Durées réglables par variables d'environnement :
     *   AUDIT_RETENTION_MOIS (défaut 12)  — journal d'activité
     *   AUDIT_IMPORT_RETENTION_MOIS (défaut 24) — journal des imports et leurs lignes
     * Peut aussi être appelée à la main / par une tâche planifiée. Retourne le nombre de lignes supprimées.
     */
    public static function purger($db): array
    {
        $res = ['activite' => 0, 'imports' => 0, 'lignes_import' => 0];
        if (!($db instanceof PDO)) {
            return $res;
        }
        $ancienMode = $db->getAttribute(PDO::ATTR_ERRMODE);
        $verrou = false;
        try {
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            // Une seule purge à la fois sur le serveur ; si une autre tourne, on ne fait rien.
            $verrou = (string)$db->query("SELECT GET_LOCK('audit_purge', 0)")->fetchColumn() === '1';
            if (!$verrou) {
                return $res;
            }
            $moisAct = self::moisRetention('AUDIT_RETENTION_MOIS', 12);
            $moisImp = self::moisRetention('AUDIT_IMPORT_RETENTION_MOIS', 24);

            $res['activite'] = $db->exec("DELETE FROM t_audit_activite
                WHERE date_evt < DATE_SUB(NOW(), INTERVAL $moisAct MONTH) LIMIT " . self::PURGE_LOT);

            $ids = $db->query("SELECT id_import FROM t_audit_import
                WHERE date_debut < DATE_SUB(NOW(), INTERVAL $moisImp MONTH) LIMIT " . self::PURGE_LOT_IMPORTS)
                ->fetchAll(PDO::FETCH_COLUMN);
            if ($ids) {
                $in = implode(',', array_fill(0, count($ids), '?'));
                $st = $db->prepare("DELETE FROM t_audit_import_ligne WHERE id_import IN ($in)");
                $st->execute($ids);
                $res['lignes_import'] = $st->rowCount();
                $st = $db->prepare("DELETE FROM t_audit_import WHERE id_import IN ($in)");
                $st->execute($ids);
                $res['imports'] = $st->rowCount();
            }
        } catch (\Throwable $ex) {
            // Tables absentes, droits insuffisants… : la purge est facultative.
        } finally {
            if ($verrou) {
                try {
                    $db->query("SELECT RELEASE_LOCK('audit_purge')");
                } catch (\Throwable $ignore) {
                }
            }
            try {
                $db->setAttribute(PDO::ATTR_ERRMODE, $ancienMode);
            } catch (\Throwable $ignore) {
            }
        }
        return $res;
    }

    private static function moisRetention(string $var, int $defaut): int
    {
        $v = getenv($var);
        $v = ($v === false || $v === '') ? ($_ENV[$var] ?? $_SERVER[$var] ?? $defaut) : $v;
        $v = (int)$v;
        return $v >= 1 ? $v : $defaut;   // jamais 0 : on ne vide pas tout par erreur de configuration
    }

    private static function cut($v, int $max): ?string
    {
        if ($v === null) {
            return null;
        }
        $v = (string)$v;
        return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
    }
}
