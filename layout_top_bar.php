<?php
$is_mobile  = "";
$MobileRun  = 0;
$UseNativeGPS  = 1;
?>
<?php
$menu_portail = $menu_portail ?? (new Menu($db, $utilisateur))->groupes($active ?? '');
// Entrée cherche dans la liste ouverte, sinon dans la première à laquelle l'utilisateur a droit
$pages_permises = array_column(array_merge([], ...array_column($menu_portail, 'entrees')), 'lien');
$listes_recherche = array_intersect_key(['lst_identifs.php' => ['Identifications', 'id-card'], 'lst_install.php' => ['Installations', 'plug'], 'lst_control.php' => ['Contrôles', 'clipboard-check']], array_flip($pages_permises));
$page_recherche = basename($_SERVER['SCRIPT_NAME']);
$page_recherche = isset($listes_recherche[$page_recherche]) ? $page_recherche : array_key_first($listes_recherche);
?>
<header class="pt-barre">
    <button type="button" class="pt-bouton-icone pt-barre__menu" data-menu="ouvrir" aria-controls="sidebar" aria-expanded="false" aria-label="Ouvrir le menu"><?php echo Ui::icone('bars'); ?></button>
    <a class="pt-barre__logo" href="accueil.php"><img src="assets/imgs/logo-white.png" alt="Blue App, accueil"></a>
    <div class="pt-barre__site" title="Votre site"><?php echo Ui::icone('map-marker-alt'); ?><span><?php echo Ui::e($USER_SITENAME); ?></span></div>
    <?php if ($page_recherche) { ?>
        <form class="pt-barre__recherche" action="<?php echo $page_recherche; ?>" method="get" role="search" data-listes="<?php echo Ui::e(json_encode($listes_recherche, JSON_UNESCAPED_UNICODE)); ?>">
            <?php echo Ui::icone('search'); ?>
            <input type="search" name="q" id="recherche" required autocomplete="off" placeholder="Rechercher un client, un compteur, un PA, une page" aria-label="Rechercher" role="combobox" aria-expanded="false" aria-controls="recherche-resultats" aria-autocomplete="list" value="<?php echo Ui::e(is_string($_GET['q'] ?? '') && basename($_SERVER['SCRIPT_NAME']) === $page_recherche ? $_GET['q'] ?? '' : ''); ?>">
            <kbd title="Appuyez sur / pour chercher">/</kbd>
            <button type="button" class="pt-bouton-icone pt-barre__fermer" data-recherche="fermer" aria-label="Fermer la recherche"><?php echo Ui::icone('times'); ?></button>
            <div class="pt-resultats" id="recherche-resultats" role="listbox" aria-label="Résultats" hidden></div>
        </form>
        <button type="button" class="pt-bouton-icone pt-barre__loupe" data-recherche="ouvrir" aria-label="Rechercher"><?php echo Ui::icone('search'); ?></button>
    <?php } ?>
    <div class="pt-barre__pilule" data-horloge title="Date et heure"><?php echo Ui::icone('calendar-alt'); ?><span><?php echo date('d/m · H:i'); ?></span></div>
    <button type="button" class="pt-bouton-icone pt-barre__theme" data-theme-bouton aria-pressed="false" aria-label="Mode sombre" title="Mode sombre"><?php echo Ui::icone('moon'), Ui::icone('sun'); ?></button>
    <div class="pt-barre__fin dropdown">
        <button type="button" class="pt-compte" id="menuCompte" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Mon compte">
            <span class="pt-initiales" aria-hidden="true"><?php echo Ui::e(Ui::initiales($utilisateur->nom_utilisateur)); ?></span>
            <span class="pt-compte__nom"><?php echo Ui::e($utilisateur->nom_utilisateur); ?></span>
            <?php echo Ui::icone('chevron-down'); ?>
        </button>
        <div class="dropdown-menu dropdown-menu-right" aria-labelledby="menuCompte">
            <?php if ($utilisateur->HasDroits("10_430")) { ?>
                <a class="dropdown-item edit-pwd" href="#" data-toggle="modal" data-target="#dlg_edit_pwd"><?php echo Ui::icone('key'); ?>Modifier le mot de passe</a>
            <?php } ?>
            <a class="dropdown-item" href="controller.php?view=logout"><?php echo Ui::icone('power-off'); ?>Se déconnecter</a>
        </div>
    </div>
</header>
