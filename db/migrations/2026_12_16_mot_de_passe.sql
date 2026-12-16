-- Un mot de passe haché fait 60 caractères ou plus : la colonne (50) est trop courte.
-- Sans effet sur les mots de passe existants.
ALTER TABLE t_utilisateurs MODIFY mot_de_passe VARCHAR(255) NOT NULL;
