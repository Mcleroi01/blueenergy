  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title><?php echo $page_title; ?> | <?php echo $APP_NAME ?? 'Blue App'; ?></title>
  <script>
    /* Largeur du menu conservée entre les pages. */
    (function (racine) {
      try {
        racine.classList.toggle('menu-reduit', localStorage.getItem('menu-reduit') === '1');
      } catch (e) {}
    })(document.documentElement);

    /* Thème choisi sur ce poste, posé avant l'affichage. Boutons : [data-theme-bouton] */
    (function (racine) {
      function poser(t) {
        racine.setAttribute('data-theme', t === 'dark' ? 'dark' : 'light');
        document.querySelectorAll('[data-theme-bouton]').forEach(function (b) { b.setAttribute('aria-pressed', t === 'dark'); });
      }
      function lire() { try { return localStorage.getItem('theme'); } catch (e) { return null; } }
      poser(lire());
      document.addEventListener('DOMContentLoaded', function () { poser(lire()); });
      window.addEventListener('storage', function (e) { if (e.key === 'theme') poser(e.newValue); });
      document.addEventListener('click', function (e) {
        if (!e.target.closest || !e.target.closest('[data-theme-bouton]')) return;
        var t = racine.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        try { localStorage.setItem('theme', t); } catch (x) {}
        poser(t);
      });
    })(document.documentElement);
  </script>
  <!-- Tell the browser to be responsive to screen width -->
  <meta content="width=device-width, initial-scale=1" name="viewport">
  <link rel="icon" type="image/png" href="image/logo.png" />
  <!-- <link rel="icon" href="favicon.ico" />  -->

  <link href="assets/css/css-loader.css" rel="stylesheet" media="screen" />
  <link href="assets/css/breadcrumb.css" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/bootstrap.min.css" media="screen">
  <link href="assets/css/style-circular.css" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/base.css">
  <link rel="stylesheet" href="assets/css/fontawesome-all.css">
  <link rel="stylesheet" href="assets/css/tempusdominus-bootstrap-4.css" />
  <!-- Sweetalert Css -->
  <link href="assets/css/sweetalert.css" rel="stylesheet" />
  <link href="assets/css/glyphicon.css" rel="stylesheet" />

  <link href="assets/css/bootstrap-datetimepicker.min.css" rel="stylesheet" media="screen">
  <link href="assets/css/parsley.css" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/newstyle.css">
  <link rel="stylesheet" href="assets/css/portail.css?v=<?php echo filemtime(__DIR__ . '/assets/css/portail.css'); ?>">
