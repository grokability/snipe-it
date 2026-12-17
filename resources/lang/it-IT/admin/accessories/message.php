<?php

return [

    'does_not_exist' => 'L\'accessorio [:id] non esiste.',
    'not_found' => 'Questo accessorio non è stato trovato.',
    'assoc_users' => 'Questo Accessorio ha attualmente :count articoli assegnati agli utenti. Si prega di ritirare gli Accessori e riprovare. ',

    'create' => [
        'error' => 'L\'Accessorio non è stato creato, si prega di riprovare.',
        'success' => 'Accessorio creato con successo.',
    ],

    'update' => [
        'error' => 'L\'Accessorio non è stato aggiornato, si prega di riprovare',
        'success' => 'Accessorio aggiornato con successo.',
    ],

    'delete' => [
        'confirm' => 'Sei sicuro di voler eliminare quest\'Accessorio?',
        'error' => 'Si è verificato un problema cercando di eliminare l\'accessorio. Si prega di riprovare.',
        'success' => 'L\'accessorio è stato eliminato con successo.',
        'bulk_success' => 'Accessorio eliminato con successo.|:count accessori eliminati con successo.',
        'partial_success' => ':count accessorio eliminato con successo, ma altri non possono essere eliminati. Vedi sotto per dettagli.|:count accessori eliminati con successo, ma altri non possono essere eliminati. Vedi sotto per dettagli.',
    ],

    'checkout' => [
        'error' => 'L\'accessorio non è stato assegnato, si prega di riprovare',
        'success' => 'Accessorio assegnato correttamente.',
        'unavailable' => 'Accessorio non disponibile per l\'assegnazione. Controlla la quantità disponibile',
        'user_does_not_exist' => 'Questo utente non è valido. Riprova.',
        'checkout_qty' => [
            'lte' => 'Al momento c\'è solo un accessorio disponibile di questo tipo, ma si sta cercando di assegnarne :checkout_qty. Si prega di modificare la quantità da assegnare oppure la quantità totale in magazzino di questo accessorio e poi riprovare.|Ci sono :number_currently_remaining accessori disponibili in magazzino, ma si sta cercando di assegnarne :checkout_qty. Si prega di regolare la quantità da assegnare oppure la quantità totale in magazzino di questo accessorio e poi riprovare.',
        ],

    ],

    'checkin' => [
        'error' => 'L\'accessorio non è stato restituito correttamente, riprova',
        'success' => 'Accessorio restituito con successo.',
        'user_does_not_exist' => 'Questo utente non è valido. Riprova.',
    ],

    'restore' => [
        'error' => 'L\'accessorio non è stato ripristinato, riprova',
        'success' => 'Accessorio ripristinato con successo.',
    ],

    'bulk' => [
        'no_accessories_selected' => 'Non sono stati selezionati accessori.',
        'no_action_selected' => 'Scegli un\'azione dal menu a discesa.',
        'no_fields_updated' => 'Nessun campo è stato modificato, quindi niente è stato aggiornato.',
        'skipped_unauthorized' => ':count accessory(s) sono stati saltati perché non hai il permesso di aggiornarli.',

        'update' => [
            'success' => ':count accessorio è stato aggiornato.<unk>:count accessori sono stati aggiornati.',
            'none_updated' => 'L\'accessorio selezionato non ha potuto essere aggiornato. Per i dettagli, consulta gli errori riportati di seguito.|Nessuno degli accessori selezionati ha potuto essere aggiornato. Per i dettagli, consulta gli errori riportati di seguito.',
        ],

        'restore' => [
            'success' => ':count accessorio è stato ripristinato.|:count accessori sono stati ripristinati.',
        ],

        'checkin_selected' => [
            'no_rows_selected' => 'Non sono stati selezionati accessori checkout.',
            'success' => 'È stato restituito:count prestito di accessorio.|Sono stati restituiti:count prestiti di accessori.',
        ],

        'checkout' => [
            'nothing_selectable' => 'Nessuno degli accessori selezionati può essere assegnato. Gli accessori archiviati e quelli senza scorte residue sono esclusi.',
            'excluded_notice' => 'I seguenti accessori sono stati esclusi da questa assegnazione perché archiviati o senza scorte residue:',
            'skipped_archived' => ':name è stato saltato perché archiviato.',
            'skipped_unavailable' => ':name è stato saltato perché al momento non ci sono unità disponibili.',
            'skipped_company_mismatch' => ':name è stato saltato perché appartiene a un\'azienda diversa (:item_company) rispetto alla destinazione selezionata.',
            'summary' => ':checked_out accessori su :total sono stati assegnati.',
        ],
    ],
];
