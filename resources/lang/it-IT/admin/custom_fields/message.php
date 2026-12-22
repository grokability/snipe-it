<?php

return [

    'field' => [
        'invalid' => 'Il campo non esiste.',
        'already_added' => 'Campo già aggiunto',
        'none_selected' => 'Nessun campo selezionato',

        'create' => [
            'error' => 'Campo non creato, riprova.',
            'success' => 'Campo creato con successo.',
            'assoc_success' => 'Campo aggiunto correttamente al fieldset.',
        ],

        'update' => [
            'error' => 'Campo non aggiornato, riprova',
            'success' => 'Campo aggiornato con successo.',
        ],

        'delete' => [
            'confirm' => 'Si è sicuri di voler cancellare questo campo?',
            'error' => 'C\'è stato un problema cancellando il campo. Riprova.',
            'success' => 'Campo cancellato con successo.',
            'in_use' => 'Campo ancora in uso.',
            'in_use_named' => ':name è ancora associato ad almeno un set di campi e non può essere eliminato.',
            'bulk_success' => 'Campo eliminato con successo.|:count campi sono stati eliminati con successo.',
            'partial_success' => ':count campo è stato eliminato con successo, ma altri non hanno potuto essere eliminati. Vedi i dettagli di seguito.|:count campi sono stati eliminati con successo, ma altri non hanno potuto essere eliminati. Vedi i dettagli di seguito.',
        ],

    ],

    'fieldset' => [

        'does_not_exist' => 'Fieldset non esiste',

        'create' => [
            'error' => 'Il Fieldset non è stato creato, riprova.',
            'success' => 'Fieldset creato con successo.',
        ],

        'update' => [
            'error' => 'Il Fieldset non è stato aggiornato, riprova',
            'success' => 'Fieldset aggiornato con successo.',
        ],

        'delete' => [
            'confirm' => 'Si è sicuri di voler cancellare questo fieldset?',
            'error' => 'C\'è stato un problema cancellando il fieldset. Riprova.',
            'success' => 'Fieldset cancellato con successo.',
            'in_use' => 'Fieldset ancora in uso.',
            'in_use_named' => ':name è ancora associato ad almeno un modello di bene e non può essere eliminato.',
            'bulk_success' => 'Set di campi eliminato con successo.|:count set di campi sono stati eliminati con successo.',
            'partial_success' => ':count set di campi è stato eliminato con successo, ma altri non hanno potuto essere eliminati. Vedi i dettagli di seguito.|:count set di campi sono stati eliminati con successo, ma altri non hanno potuto essere eliminati. Vedi i dettagli di seguito.',
        ],

        'clone' => [
            'success' => 'Set di campi clonato con successo.',
        ],

    ],

    'fieldset_default_value' => [

        'error' => 'Errore durante la convalida dei valori fieldset predefiniti.',

    ],

];
