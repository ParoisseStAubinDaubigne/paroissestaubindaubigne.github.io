# Site de la paroisse Saint-Aubin de l'Illet

Application PHP et MySQL hébergée chez OVH (paroisse-saint-aubin-illet.org), déployée depuis cette
branche par la fonction Git de l'hébergement.

- `index.php` : site public (accueil, messes, agenda, vos questions, vie paroissiale, la paroisse, contact).
- `admin.php` : espace modérateurs (questions, demandes, contenus, comptes, paramètres, journal, mode d'emploi).
- `cron.php` : tâche horaire ; relève la boîte du site, applique les messages types et la feuille de messe
  (lue par l'API Anthropic), retire les éléments périmés, envoie le compte rendu quotidien.
- `courrier.php` : lecture IMAP et interprétation des messages.
- `install.php` : installation unique ; la configuration est écrite hors du dossier public.

Aucun mot de passe ni aucune clé ne figure dans ce dépôt.
