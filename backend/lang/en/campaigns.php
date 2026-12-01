<?php

return [
    'mail' => [
        'button' => 'Book my seat',
        'reason' => 'You are receiving this email because you agreed to receive news from :organization.',
        'unsubscribe' => 'Stop receiving these emails',
        'sent_with' => 'Sent with kassEvent',
        'sample_name' => 'Marie',
        'test' => '[Test] :subject',
    ],
    'sms' => [
        // Le SMS tel qu'il part : nom de l'organisation, texte, lien vers l'événement, lien de désinscription.
        'text' => ":organization: :text\nInfo: :link\nSTOP: :stop",
    ],
    'locked' => 'This campaign has already been sent: it can no longer be changed.',
    'no_recipients' => 'No contact can be reached on this channel for this audience: nothing to send.',
    'event_unpublished' => 'Publish the event before sending: the email button would lead to a closed page.',
    'not_scheduled' => 'This campaign is not scheduled.',
    'test_email_only' => 'Tests are sent by email only.',
    'channel_unavailable' => 'This channel is not available on this platform yet.',
    'no_email' => 'Your account has no email address.',
];
