<?php

return [

    'does_not_exist' => 'Il Componente non esiste.',

    'create' => [
        'error' => 'Il Componente non è stato creato, riprova.',
        'success' => 'Componente creato correttamente.',
    ],

    'update' => [
        'error' => 'Il Componente non è stato aggiornato, riprova',
        'success' => 'Componente aggiornato correttamente.',
    ],

    'restore' => [
        'error' => 'Il componente non è stato ripristinato, riprova',
        'success' => 'Componente ripristinato con successo.',
    ],

    'delete' => [
        'confirm' => 'Sei sicuro di voler eliminare questo Componente?',
        'error' => 'Si è verificato un problema durante l\'eliminazione del componente. Riprova.',
        'success' => 'Il componente è stato eliminato correttamente.',
        'error_qty' => 'Alcuni componenti di questo tipo sono ancora assegnati. Effettuane la Restituzione e riprova.',
    ],

    'checkout' => [
        'error' => 'Il Componente non è stato assegnato, si prega di riprovare',
        'success' => 'Componente assegnato con successo.',
        'user_does_not_exist' => 'Questo utente non è valido. Riprova.',
        'unavailable' => 'Non ci sono abbastanza componenti: ne rimangono :remaining , ne servono :requested ',
    ],

    'bulk' => [
        'no_components_selected' => 'Nessun componente selezionato.',
        'no_action_selected' => 'Scegli un\'azione dal menu a tendina.',
        'no_fields_updated' => 'Nessun campo è stato modificato, quindi niente è stato aggiornato.',
        'skipped_unauthorized' => ':count componente/i sono stati saltati perché non hai il permesso di aggiornarli.',

        'update' => [
            'success' => ':count componente è stato aggiornato.|:count componenti sono stati aggiornati.',
            'none_updated' => 'Il componente selezionato non ha potuto essere aggiornato. Vedi gli errori di seguito per i dettagli.|Nessuno dei componenti selezionati ha potuto essere aggiornato. Vedi gli errori di seguito per i dettagli.',
        ],

        'delete' => [
            'success' => ':count componente è stato eliminato.|:count componenti sono stati eliminati.',
            'partial_success' => ':count componente è stato eliminato. Vedi gli errori di seguito per gli altri.|:count componenti sono stati eliminati. Vedi gli errori di seguito per gli altri.',
        ],

        'restore' => [
            'success' => ':count componente è stato ripristinato.|:count componenti sono stati ripristinati.',
        ],

        'checkin_selected' => [
            'no_rows_selected' => 'Nessun componente assegnato è stato selezionato.',
            'success' => ':unit_count unità restituita su :count assegnazione.|:unit_count unità restituite su :count assegnazioni.',
        ],
    ],

    'checkin' => [
        'error' => 'Componente non restituito, riprova',
        'success' => 'Componente restituito con successo.',
        'user_does_not_exist' => 'Questo utente non è valido. Riprova.',
    ],

];
