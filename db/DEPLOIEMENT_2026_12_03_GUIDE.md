# Mise en production du 03/12/2026 — guide pour l'équipe serveur

Contenu de la mise à jour (branche `fix/import-controle`) :

- import en masse des assignations de contrôle fiabilisé ;
- journal d'audit (activité et imports) ;
- module « Compteurs disparus » (détection et récupération) ;
- rapport d'identification : nouvel onglet « LISTE IDENTIFICATIONS » (nom, adresse, GPS…).

Durée estimée : 20 minutes. **Aucune table existante n'est modifiée** : le script SQL ajoute 5 tables et 2 droits.

---

## 1. Sauvegardes (obligatoire, avant toute chose)

1. **Base de données** : phpMyAdmin → base de l'application → onglet **Exporter** → méthode « Rapide », format SQL → **Exécuter**. Garder le fichier.
2. **Code** : dans le dossier de l'application, noter le commit actuel :

   ```bash
   git rev-parse HEAD
   ```

   Conserver la valeur affichée : c'est elle qui permet de revenir en arrière.

## 2. Changer de dépôt (une seule fois)

Le serveur récupérait le code depuis `https://github.com/magentaCardozo/blue-app.git`, qui n'est plus maintenu.
Il récupère désormais le code depuis le dépôt de l'équipe actuelle : `https://github.com/Mcleroi01/blueenergy.git`.
L'historique est compatible : tout ce que contenait l'ancien dépôt est déjà inclus dans le nouveau.

Dans le dossier de l'application sur le serveur :

```bash
git remote -v
```

Repérer le nom du remote qui pointe vers `magentaCardozo/blue-app` (en général `origin`), puis :

```bash
git remote set-url origin https://github.com/Mcleroi01/blueenergy.git
git remote -v
```

(remplacer `origin` par le nom repéré s'il est différent). La seconde commande doit maintenant afficher `Mcleroi01/blueenergy`.

**Accès** : le dépôt est privé, le serveur doit s'authentifier. Au premier `git fetch`, GitHub demande un identifiant :

- nom d'utilisateur : le compte GitHub qui a accès au dépôt ;
- mot de passe : **un jeton d'accès** (pas le mot de passe du compte), créé par le propriétaire du dépôt dans GitHub → *Settings* → *Developer settings* → *Personal access tokens* → *Fine-grained tokens*, limité au dépôt `blueenergy`, permission *Contents : Read-only*.

Un jeton en lecture seule permet au serveur de récupérer le code sans pouvoir rien modifier sur GitHub.

## 3. Récupérer le code

```bash
git status
```

- Si des fichiers apparaissent comme modifiés (`modified:`), **s'arrêter et prévenir l'équipe de développement** : ce sont des modifications faites directement sur le serveur, il ne faut pas les écraser.
- Sinon :

```bash
git fetch origin
git checkout fix/import-controle
git pull
```

`git log --oneline -1` doit alors afficher le dernier commit de la branche.

Les fichiers de configuration du serveur (`.env`, `.env.local`) ne sont pas dans Git : ils ne sont pas touchés.

Pour les mises à jour suivantes, seules les commandes `git fetch origin` puis `git pull` seront nécessaires.

## 4. Mettre à jour la base de données

1. phpMyAdmin → base de l'application → onglet **Importer**.
2. Choisir le fichier `db/DEPLOIEMENT_2026_12_03.sql` (présent dans le dossier de l'application après l'étape 3).
3. Jeu de caractères du fichier : **utf-8**. Cliquer sur **Importer** (ou **Exécuter**).
4. En bas du résultat, le tableau de **VÉRIFICATION** doit afficher **OK** sur ses 3 lignes.

Le script peut être relancé sans risque s'il a été interrompu : il ne crée rien en double.

## 5. Vérifier dans l'application

Se connecter avec un compte **Administrateur** :

- menu **Audit** : la page s'ouvre, la connexion qui vient d'être faite y figure ;
- menu **Compteurs disparus** : la page s'ouvre, cliquer sur **Analyser** ;
- **Reporting → Liste d'identifications** : extraire une courte période (un mois) ; le fichier Excel contient l'onglet **LISTE IDENTIFICATIONS** ;
- **Assignation directe pour Contrôle** : un petit import Excel de test se termine sans erreur.

## 6. En cas de problème : revenir en arrière

```bash
git checkout <commit noté à l'étape 1>
```

Les nouvelles tables peuvent rester en place : l'ancienne version du code ne les utilise pas. Ne restaurer la sauvegarde de la base qu'en dernier recours (elle effacerait les données saisies depuis).

---

Notes techniques :

- serveur MySQL 5.7 ou plus (ou MariaDB) ;
- les journaux d'audit se purgent automatiquement (12 mois pour l'activité, 24 mois pour les imports), réglables par les variables d'environnement `AUDIT_RETENTION_MOIS` et `AUDIT_IMPORT_RETENTION_MOIS` ;
- l'onglet « LISTE IDENTIFICATIONS » est limité à 40 000 lignes par extraction : au-delà, il demande de réduire la période.
