<?php
// Menu latéral : les entrées et leurs droits sont dans classes/Menu.php
$menu_portail = $menu_portail ?? (new Menu($db, $utilisateur))->groupes($active ?? '');
?>
<aside class="pt-menu" id="sidebar" aria-label="Menu principal">
    <div class="pt-menu__tete">
        <a href="accueil.php"><img src="assets/imgs/logo-blue-app2.svg" alt="Blue App, accueil"></a>
        <button type="button" class="pt-bouton-icone pt-menu__fermer" data-menu="fermer" aria-label="Fermer le menu"><?php echo Ui::icone('times'); ?></button>
    </div>
    <div class="pt-menu__recherche">
        <?php echo Ui::icone('search'); ?>
        <input type="search" id="menu-recherche" placeholder="Aller à une page" aria-label="Rechercher une page du menu" autocomplete="off">
    </div>
    <nav class="pt-menu__liste">
        <a class="pt-lien<?php echo ($active ?? '') === 'dashboard' ? ' est-actif' : ''; ?>" href="accueil.php" <?php echo ($active ?? '') === 'dashboard' ? 'aria-current="page"' : ''; ?>><?php echo Ui::icone('home'); ?><span>Accueil</span></a>
        <?php (function ($groupes) { // fonction : ses variables ne doivent pas écraser celles de la page
            foreach ($groupes as $groupe) { ?>
            <details <?php echo $groupe['ouvert'] ? 'open' : ''; ?>>
                <summary><?php echo Ui::e($groupe['titre']), Ui::icone('chevron-down'); ?></summary>
                <ul>
                    <?php foreach ($groupe['entrees'] as $entree) { ?>
                        <li><a class="pt-lien<?php echo $entree['actif'] ? ' est-actif' : ''; ?>" href="<?php echo Ui::e($entree['lien']); ?>" <?php echo $entree['actif'] ? 'aria-current="page"' : ''; ?>><?php echo $entree['icone'] ? Ui::icone($entree['icone']) : ''; ?><span><?php echo Ui::e($entree['libelle']); ?></span></a></li>
                    <?php } ?>
                </ul>
            </details>
        <?php }
        })($menu_portail); ?>
        <p class="pt-menu__vide" hidden>Aucune page ne porte ce nom.</p>
    </nav>
    <div class="pt-menu__pied">
        <a class="pt-lien" href="apk/blue-app.apk"><?php echo Ui::icone('download'); ?><span>Application mobile</span></a>
    </div>
</aside>
<div class="pt-voile" data-menu="fermer"></div>
