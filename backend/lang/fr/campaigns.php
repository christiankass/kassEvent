<?php

return [
    'mail' => [
        'button' => 'Réserver ma place',
        'reason' => 'Vous recevez cet e-mail car vous avez accepté de recevoir les nouvelles de :organization.',
        'unsubscribe' => 'Ne plus recevoir ces e-mails',
        'sent_with' => 'Envoyé avec kassEvent',
        'sample_name' => 'Marie',
        'test' => '[Essai] :subject',
    ],
    'sms' => [
        // Le SMS tel qu'il part : nom de l'organisation, texte, lien vers l'événement, lien de désinscription.
        'text' => ":organization : :text\nInfos : :link\nSTOP : :stop",
    ],
    'locked' => 'Cette campagne est déjà partie : elle ne peut plus être modifiée.',
    'no_recipients' => 'Aucun contact joignable sur ce canal pour ce public : rien à envoyer.',
    'event_unpublished' => 'Publiez l\'événement avant d\'envoyer : le bouton de l\'e-mail mènerait à une page fermée.',
    'not_scheduled' => 'Cette campagne n\'est pas programmée.',
    'test_email_only' => 'Les essais ne partent que par e-mail.',
    'channel_unavailable' => "Ce canal n'est pas disponible sur cette plateforme pour l'instant.",
    'no_email' => 'Votre compte n\'a pas d\'adresse e-mail.',
];
