<?php

return [

    'invalid_category_type' => 'La categoria deve essere consumabile.',
    'does_not_exist' => 'Il consumabile non esiste.',

    'create' => [
        'error' => 'Il consumabile non è stato creato, prova di nuovo.',
        'success' => 'Il consumabile è stato creato con successo.',
    ],

    'update' => [
        'error' => 'Il consumabile non è stato aggiornato, prova di nuovo',
        'success' => 'Il consumabile è stato aggiornato con successo.',
    ],

    'delete' => [
        'confirm' => 'Sei sicuro di voler cancellare questo consumabile?',
        'error' => 'C\'è stato un problema durante l\'eliminazione del consumabile. Prova di nuovo.',
        'success' => 'Il consumabile è stato cancellato con successo.',
        'bulk_success' => 'Consumabile eliminato con successo.|:count consumabili sono stati eliminati con successo.',
        'partial_success' => ':count consumabile è stato eliminato con successo, ma altri non hanno potuto essere eliminati. Vedi i dettagli di seguito.|:count consumabili sono stati eliminati con successo, ma altri non hanno potuto essere eliminati. Vedi i dettagli di seguito.',
    ],

    'checkout' => [
        'error' => 'Il Consumabile non è stato assegnato, prova di nuovo',
        'success' => 'Il Consumabile è stato assegnato con successo.',
        'user_does_not_exist' => 'Questo utente non è valido. Riprova.',
        'unavailable' => 'Non ci sono abbastanza consumabili per questa assegnazione. Controlla la quantità rimasta. ',
    ],

    'consumed' => [
        'success' => 'Distribuzione segnata come consumata.',
        'bulk_success' => ':count distribuzione è stata segnata come consumata.|:count distribuzioni sono state segnate come consumate.',
        'already' => 'Questa distribuzione è già stata segnata come consumata.',
        'error' => 'Impossibile segnare la distribuzione come consumata, riprova.',
        'no_rows_selected' => 'Nessuna distribuzione valida selezionata.',
    ],

    'checkin' => [
        'error' => 'Il consumabile non è stato restituito, riprova',
        'success' => 'Consumabile restituito con successo.',
        'user_does_not_exist' => 'Questo utente non è valido. Riprova.',
    ],

    'restore' => [
        'error' => 'Il consumabile non è stato ripristinato, riprova',
        'success' => 'Consumabile ripristinato con successo.',
    ],

    'bulk' => [
        'no_consumables_selected' => 'Nessun consumabile selezionato.',
        'no_action_selected' => 'Scegli un\'azione dal menu a tendina.',
        'no_fields_updated' => 'Nessun campo è stato modificato, quindi niente è stato aggiornato.',
        'skipped_unauthorized' => ':count consumabile/i sono stati saltati perché non hai il permesso di aggiornarli.',
        'consumed_appended' => ':count distribuzione in sospeso è stata segnata come consumata.|:count distribuzioni in sospeso sono state segnate come consumate.',

        'update' => [
            'success' => ':count consumabile è stato aggiornato.|:count consumabili sono stati aggiornati.',
            'none_updated' => 'Il consumabile selezionato non ha potuto essere aggiornato. Vedi gli errori di seguito per i dettagli.|Nessuno dei consumabili selezionati ha potuto essere aggiornato. Vedi gli errori di seguito per i dettagli.',
        ],

        'restore' => [
            'success' => ':count consumabile è stato ripristinato.|:count consumabili sono stati ripristinati.',
        ],
    ],
];
