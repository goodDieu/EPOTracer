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
];
