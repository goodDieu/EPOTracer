<?php

return [
    // Verrouillage temporaire du compte après des échecs de connexion répétés.
    'verrouillage' => [
        'tentatives_max' => (int) env('SECURITE_TENTATIVES_MAX', 5),
        'duree_minutes' => (int) env('SECURITE_DUREE_VERROUILLAGE', 15),
    ],

    // Limitation de débit des routes publiques d'authentification (par minute).
    'limites' => [
        'auth_par_email' => (int) env('SECURITE_LIMITE_AUTH_EMAIL', 5),
        'auth_par_ip' => (int) env('SECURITE_LIMITE_AUTH_IP', 20),
    ],

    // Mot de passe des comptes de démonstration (DemoSeeder) : développement uniquement.
    'demo_password' => (string) env('DEMO_PASSWORD', 'Demo-EPOTracer-2026!'),

    // Au-delà de ce nombre de lignes, un export est généré en file d'attente puis notifié.
    'seuil_export_file' => (int) env('SEUIL_EXPORT_FILE', 500),
];
