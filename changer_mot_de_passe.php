<?php
session_start();
$page_title = "Changer le mot de passe";

require_once 'vendor/autoload.php';
require_once 'loader/init.php';
Autoloader::Load('classes');

$database = new Database();
$db = $database->getConnection();
$utilisateur = new Utilisateur($db);

if (!$utilisateur->is_logged_in()) {
	$utilisateur->redirect('login.php');
}
$utilisateur->readOne();

if (empty($_SESSION['jeton_mdp'])) {
	$_SESSION['jeton_mdp'] = bin2hex(random_bytes(16));
}

$erreur = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!hash_equals($_SESSION['jeton_mdp'], (string)($_POST['jeton'] ?? ''))) {
		$erreur = 'Page expirée : recommencez';
	} elseif (($_POST['nouveau'] ?? '') !== ($_POST['confirmation'] ?? '')) {
		$erreur = 'Les deux nouveaux mots de passe sont différents';
	} else {
		$r = $utilisateur->changerMotDePasse($_SESSION['uSession'], $_POST['actuel'] ?? '', $_POST['nouveau'] ?? '');
		if ($r['error'] === 0) {
			unset($_SESSION['jeton_mdp']);
			$utilisateur->redirect('accueil.php');
		}
		$erreur = $r['message'];
	}
}
?>
<!DOCTYPE html>
<html lang="fr">

<head>
	<style>
		html,
		body {
			height: 100%;
		}

		body {
			display: flex;
			align-items: center;
			padding: 40px 0;
		}
	</style>
	<?php include_once "layout_style.php"; ?>
</head>

<body>
	<div class="block-login d-flex d-lg-block flex-column justify-content-center">
		<div class="container-fluid">
			<div class="row justify-content-center align-items-center">
				<div class="col-lg-6 col-md-8">
					<div class="card card-login">
						<div class="text-center">
							<h1>Nouveau mot de passe</h1>
							<p class="mb-2">
								<?php if (!empty($_SESSION['mdp_a_changer'])) { ?>
									Votre compte utilise encore le mot de passe par défaut.<br>Choisissez-en un nouveau pour continuer.
								<?php } else { ?>
									Choisissez un nouveau mot de passe.
								<?php } ?>
							</p>
						</div>
						<?php if ($erreur !== null) { ?>
							<div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($erreur); ?></div>
						<?php } ?>
						<form action="changer_mot_de_passe.php" method="post">
							<input type="hidden" name="jeton" value="<?php echo $_SESSION['jeton_mdp']; ?>">
							<div class="form-group">
								<label for="actuel">Mot de passe actuel</label>
								<input class="form-control" id="actuel" name="actuel" type="password" autocomplete="current-password" required>
							</div>
							<div class="form-group">
								<label for="nouveau">Nouveau mot de passe (<?php echo MotDePasse::LONGUEUR_MIN; ?> caractères minimum)</label>
								<input class="form-control" id="nouveau" name="nouveau" type="password" autocomplete="new-password" minlength="<?php echo MotDePasse::LONGUEUR_MIN; ?>" required>
							</div>
							<div class="form-group">
								<label for="confirmation">Confirmer le nouveau mot de passe</label>
								<input class="form-control" id="confirmation" name="confirmation" type="password" autocomplete="new-password" required>
							</div>
							<button class="btn btn-login" type="submit">Enregistrer</button>
							<p class="text-center mt-3 mb-0"><a href="controller.php?view=logout">Se déconnecter</a></p>
						</form>
					</div>
				</div>
			</div>
		</div>
	</div>
</body>

</html>
