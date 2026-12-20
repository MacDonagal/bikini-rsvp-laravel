<?php

// Réglages de la fête, lus dans .env (mêmes noms de variables que la version Python).
return [
    'admin_username' => env('ADMIN_USERNAME', 'admin'),
    'admin_password' => env('ADMIN_PASSWORD', ''),
    'cookie_secure' => filter_var(env('COOKIE_SECURE', false), FILTER_VALIDATE_BOOLEAN),

    'title' => env('EVENT_TITLE') ?: "Nos 30 ans sous l'océan",
    'location' => env('EVENT_LOCATION') ?: 'Adresse à définir',
    'timezone' => env('EVENT_TIMEZONE') ?: 'Europe/Brussels',
    'date' => env('EVENT_DATE') ?: '2027-07-03T16:00:00',
    'duration_hours' => (float) (env('EVENT_DURATION_HOURS') ?: 6),
    'deadline' => env('RSVP_DEADLINE') ?: null,
    'dress_code' => env('EVENT_DRESS_CODE') ?: "Thème Bob l'éponge : chemise hawaïenne, bermuda, couleurs vives… "
        .'ou carrément ton personnage préféré de Bikini Bottom !',
    'maps_url' => env('EVENT_MAPS_URL') ?: '',
    'site_url' => rtrim((string) env('SITE_URL', ''), '/'),

    // Commande en platines de pizza : personnes par platine (un enfant compte pour moitié).
    'platter_people' => (float) (env('PLATTER_PEOPLE') ?: 6),

    'telegram_bot_token' => trim((string) env('TELEGRAM_BOT_TOKEN', '')),
    'telegram_chat_id' => trim((string) env('TELEGRAM_CHAT_ID', '')),
];
