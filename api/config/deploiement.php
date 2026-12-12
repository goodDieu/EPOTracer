<?php

return [
    /*
    | Premier administrateur, créé au démarrage s'il n'existe encore aucun administrateur
    | (commande app:initialiser, lancée par le conteneur). Il devra changer son mot de passe
    | à la première connexion. Une fois connecté, retirez ces variables de l'hébergeur.
    */
    'admin_initial' => [
        'email' => env('INITIAL_ADMIN_EMAIL'),
        'mot_de_passe' => env('INITIAL_ADMIN_PASSWORD'),
        'nom' => env('INITIAL_ADMIN_NOM', 'Administrateur'),
        'prenom' => env('INITIAL_ADMIN_PRENOM', 'EPOTracer'),
    ],

    /*
    | Mode démonstration (jury, présentations) : jeu de démo chargé par app:demo, y compris en
    | production, uniquement si DEMO_AUTORISEE=true. Les comptes reçoivent des alias d'une seule
    | vraie boîte (DEMO_EMAIL : ma.boite@gmail.com donne ma.boite+admin@gmail.com, ma.boite+etudiant@…).
    | Le mot de passe commun (DEMO_PASSWORD) est obligatoire en production et jamais affiché.
    */
    'demo' => [
        'autorisee' => (bool) env('DEMO_AUTORISEE', false),
        // Espaces ou retour à la ligne copiés par erreur dans le tableau de bord : ignorés.
        'email' => trim((string) env('DEMO_EMAIL')),
        'mot_de_passe' => trim((string) env('DEMO_PASSWORD')),
        // Réinitialisation à distance (sans console) : une valeur libre, par exemple « jury-16-12 ». Au démarrage,
        // la base est effacée puis la démo rechargée UNE fois pour cette valeur ; changer la valeur pour recommencer.
        'reinitialiser' => env('DEMO_REINITIALISER'),
    ],
];
