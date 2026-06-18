# Choix techniques EventHub Pro

## PDO et filtres dynamiques

La recherche d'evenements utilise une construction en deux tableaux: `$conditions` pour le `WHERE` et `$having` pour les valeurs calculees comme les places disponibles. Toutes les valeurs utilisateur sont passees par des parametres nommes PDO, ce qui evite l'injection SQL. L'index `idx_events_date_category` accelere les recherches combinees par date et categorie.

## Inscription et anti-doublon

La table `registrations` contient une contrainte unique `(event_id, email)` et un token unique de 64 caracteres. Le lien de desinscription n'efface pas la ligne: il renseigne `unsubscribed_at`, ce qui garde une trace utile pour le suivi.

## Alerte 80%

Pour eviter plusieurs emails d'alerte pour le meme evenement, j'utilise la colonne `events.alert_sent`. L'envoi passe par une transaction avec `SELECT ... FOR UPDATE`, puis `alert_sent` est marque avant l'envoi. Ainsi, deux inscriptions simultanees ne peuvent pas declencher deux alertes.

## Email

Le code utilise PHPMailer si la bibliotheque est installee. Comme l'archive fournie ne contient pas PHPMailer, un fallback local ecrit les emails HTML dans `mail/outbox`. Cela permet de demontrer le flux complet pendant l'examen sans credentials SMTP reels.

## PDF

L'enonce demande TCPDF ou Dompdf, mais aucune de ces bibliotheques n'est incluse dans le projet transmis. J'ai donc ajoute `pdf/SimplePdf.php`, un generateur PDF autonome en PHP pur. Il produit le ticket, le rapport multi-pages et un graphique en barres dessine cote PHP, sans JavaScript ni image externe.

## AJAX bonus

La fonctionnalite bonus AJAX est la notification visuelle lorsqu'un evenement devient complet entre deux mises a jour du dashboard. Le dashboard interroge `api/stats.php` toutes les 30 secondes, garde en memoire les evenements deja complets, puis affiche un toast uniquement pour les nouveaux passages a 100%.

## Limite volontaire

Je n'ai pas refactorise tout le projet en MVC complet, car la priorite de l'examen est d'abord d'avoir les parties 1 a 5 fonctionnelles. Le fichier `dashboard.php` existe comme entree directe demandee, mais l'interface principale reste dans le MVP fourni.
