<?php

return [
    'facebook'  => env('SOCIAL_FACEBOOK_URL', 'https://www.facebook.com/share/1JGgisX5kK/'),

    // Renseignez SOCIAL_INSTAGRAM_URL dans le .env : l'icône Instagram n'apparaît qu'une fois le lien défini.
    'instagram' => env('SOCIAL_INSTAGRAM_URL'),

    // Numéro WhatsApp au format international, sans + ni espaces (Sénégal : 221 + 9 chiffres).
    'whatsapp'  => env('SOCIAL_WHATSAPP_NUMBER', '221705994681'),
    'whatsapp_message' => 'Bonjour IT Holding Services, j\'ai une question.',
];
