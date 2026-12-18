<?php
session_start();
// Titre de la page
$page_title = "Authentification";

// Inclusion des fichiers nécessaires
require_once 'vendor/autoload.php';
require_once 'loader/init.php';

// Chargement des classes nécessaires
Autoloader::Load('classes');


// Initialisation de la connexion à la base de données
$database = new Database();
$db = $database->getConnection();

// Création de l'objet Utilisateur
$utilisateur = new Utilisateur($db);

// Vérification si la requête vient d'un appareil mobile
$is_mobile = isset($_GET['mobile']) ? "?mobile=" . urlencode((string)$_GET['mobile']) : '';

// Initialisation des variables
$user = isset($_POST['username']) ? $_POST['username'] : '';
$response = array();

// Démarrage de la session si ce n'est pas déjà fait
if (session_status() == PHP_SESSION_NONE) {
	session_start();
}





// Si l'utilisateur est déjà connecté
if ($utilisateur->is_logged_in() == true) {
	// Récupérer les informations de l'utilisateur
	$utilisateur->readOne();

	// Rediriger l'utilisateur vers la page d'accueil
	$utilisateur->redirect('accueil.php' . $is_mobile);
}
// Si l'utilisateur soumet un formulaire de connexion
else if (isset($_POST['username']) && isset($_POST['password'])) {
	// Récupérer les données du formulaire de connexion
	$email = $_POST['username'];
	$upass = $_POST['password'];

	// Authentification de l'utilisateur
	$response = $utilisateur->login($email, $upass);

	// Vérifier si la connexion a réussi
	if (isset($response['login']) && $response['login'] == true) {
		// Récupérer les informations de l'utilisateur après la connexion
		$utilisateur->readOne();

		// Rediriger l'utilisateur vers la page d'accueil
		$utilisateur->redirect('accueil.php' . $is_mobile);
	}
}
// Commentaire pour future débogage si nécessaire
// var_dump($_POST);
// exit;

?>

<!DOCTYPE html>
<html lang="fr">

<head>
	<?php include_once "layout_style.php"; ?>
</head>

<body>
	<main class="pt-acces">
		<div class="pt-acces__marque">
			<img src="assets/imgs/logo-white.png" alt="Blue App by Blue Energy">
			<div>
				<h2>Chaque compteur, du terrain au rapport.</h2>
				<p>Identifications, installations et contrôles des compteurs Blue Energy, suivis au même endroit.</p>
				<ul class="pt-acces__modules">
					<li><?php echo Ui::pastille('id-card'); ?>Identifier</li>
					<li><?php echo Ui::pastille('plug'); ?>Installer</li>
					<li><?php echo Ui::pastille('clipboard-check'); ?>Contrôler</li>
				</ul>
			</div>
		</div>
		<div class="pt-acces__form">
			<button type="button" class="pt-bouton-icone" data-theme-bouton aria-pressed="false" aria-label="Mode sombre" title="Mode sombre"><?php echo Ui::icone('moon'), Ui::icone('sun'); ?></button>
			<div>
				<h1>Connexion</h1>
				<p class="intro">Entrez votre nom d'utilisateur et votre mot de passe.</p>
				<?php if (isset($response['error'])) { ?>
					<div class="alert alert-danger" role="alert"><?php echo $response['message']; ?></div>
				<?php } ?>
				<form action="login.php<?php echo $is_mobile; ?>" method="post">
					<div class="form-group">
						<label for="email">Utilisateur</label>
						<input class="form-control" id="email" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required <?php echo $user === '' ? 'autofocus' : ''; ?> value="<?php echo htmlspecialchars($user, ENT_QUOTES); ?>">
					</div>
					<div class="form-group">
						<label for="password">Mot de passe</label>
						<div class="pt-mdp">
							<input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required <?php echo $user !== '' ? 'autofocus' : ''; ?>>
							<button type="button" class="pt-bouton-icone" id="voir-mdp" aria-label="Afficher le mot de passe" aria-pressed="false"><i class="fas fa-eye" aria-hidden="true"></i></button>
						</div>
					</div>
					<button class="btn btn-primary btn-block" type="submit">Se connecter</button>
				</form>
			</div>
		</div>
	</main>
	<script>
		document.getElementById('voir-mdp').addEventListener('click', function() {
			var champ = document.getElementById('password');
			var visible = champ.type === 'password';
			champ.type = visible ? 'text' : 'password';
			this.setAttribute('aria-pressed', visible);
			this.setAttribute('aria-label', visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
			this.firstElementChild.className = visible ? 'fas fa-eye-slash' : 'fas fa-eye';
		});
	</script>
</body>

</html>
<?php $db = null; ?>
