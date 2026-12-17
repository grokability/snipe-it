<?php

return [
    'does_not_exist' => 'L\'azienda non esiste.',
    'deleted' => 'Azienda eliminata',
    'assoc_users' => 'Questa azienda è attualmente associata ad almeno un altro elemento (sede, utente, licenza, bene, ecc.) in Snipe-IT e non può essere eliminata. Aggiorna i tuoi modelli in modo che non facciano più riferimento a questa azienda e riprova. ',
    'create' => [
        'error' => 'L\'azienda non è stata creata, riprova.',
        'success' => 'Azienda creata con successo.',
    ],
    'update' => [
        'error' => 'Azienda non aggiornata, riprova',
        'success' => 'Azienda aggiornata con successo.',
    ],
    'delete' => [
        'confirm' => 'Sei sicuro di voler cancellare questa azienda?',
        'error' => 'Si è verificato un problema eliminando l\'azienda. Riprova.',
        'success' => 'L\'azienda è stata cancellata con successo.',
        'bulk_success' => 'Azienda eliminata con successo.|:count aziende sono state eliminate con successo.',
        'partial_success' => 'Azienda eliminata con successo. Vedi ulteriori informazioni qui sotto. | :count aziende sono state eliminate con successo. Vedi ulteriori informazioni qui sotto.',
    ],
    'webhook_fields_require_superuser' => 'I campi di configurazione del webhook (:fields) possono essere modificati solo da un superuser.',
];
