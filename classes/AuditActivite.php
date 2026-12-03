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

    /**
     * Point d'entrée central appelé dans controller.php avant le switch.
     * Journalise uniquement si $view est une action de la liste blanche.
     */
    public static function capture($db, $utilisateur, string $view, array $req): void
    {
        if (!isset(self::$actions[$view])) {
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
        self::log($db, [
            'code_utilisateur' => $utilisateur->code_utilisateur ?? null,
            'nom_utilisateur'  => $utilisateur->nom_utilisateur ?? null,
            'nom_complet'      => $utilisateur->nom_complet ?? null,
            'categorie'        => $categorie,
            'action'           => $libelle,
            'cible'            => $cible,
            'statut'           => 'OK',
        ]);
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

    private static function cut($v, int $max): ?string
    {
        if ($v === null) {
            return null;
        }
        $v = (string)$v;
        return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
    }
}
