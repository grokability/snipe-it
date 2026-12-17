<?php

return [

    'deleted' => 'Modello bene eliminato',
    'does_not_exist' => 'Il modello non esiste.',
    'no_association' => 'ATTENZIONE! Il modello di bene per questo oggetto non è valido o è mancante!',
    'no_association_fix' => 'Ciò romperà cose in modi strani e brutti. Modifica questo bene per assegnargli un modello.',
    'assoc_users' => 'Questo modello è attualmente associato ad uno o più beni e non può essere eliminato. Eliminare i beni e poi provare a eliminare nuovamente. ',
    'invalid_category_type' => 'La categoria deve essere quella di un Bene.',

    'create' => [
        'error' => 'Il modello non è stato creato, si prega di riprovare.',
        'success' => 'Modello creato con successo.',
        'duplicate_set' => 'Un modello di prodotto con quel nome, produttore e numero di modello esiste già.',
    ],

    'update' => [
        'error' => 'Il modello non è stato aggiornato, si prega di riprovare',
        'success' => 'Modello aggiornato con successo.',
    ],

    'delete' => [
        'confirm' => 'Sei sicuro di voler eliminare questo modello?',
        'error' => 'C\'è stato un problema durante la cancellazione del modello. Riprova per favore.',
        'success' => 'Modello cancellato con successo.',
    ],

    'restore' => [
        'error' => 'Il modello non è stato ripristinato, si prega di riprovare',
        'success' => 'Modello ripristinato con successo.',
    ],

    'bulkedit' => [
        'error' => 'Nessun campo è stato modificato, quindi niente è stato aggiornato.',
        'success' => 'Modello aggiornato. |:model_count modelli aggiornati con successo.',
        'warn' => 'Stai per aggiornare le proprietà del seguente modello:|Stai per modificare le proprietà dei seguenti :model_count modelli:',

    ],

    'bulkdelete' => [
        'error' => 'Non sono stati selezionati modelli, quindi non è stato eliminato nulla.',
        'nothing_deletable' => 'Nessuno dei modelli selezionati può essere eliminato perché hanno ancora Beni associati.',
        'success' => 'Modello cancellato!|:success_count modelli cancellati!',
        'success_partial' => ':success_count modelli sono stati eliminati, tuttavia non è stato possibile eliminare :fail_count modelli perché dispongono ancora di risorse associate.',
    ],

    'merge' => [
        'min_two' => 'Seleziona almeno due modelli da unire.',
        'no_target' => 'Seleziona quale modello mantenere prima di unire.',
        'not_found' => 'Uno o più dei modelli selezionati non possono essere caricati. Aggiorna l\'elenco dei modelli e riprova.',
        'information' => 'Stai per unire :count modelli. Scegli il modello che vuoi mantenere. Ogni asset collegato agli altri modelli verrà riassegnato al modello che si sceglie, quindi i modelli sorgente verranno eliminati.',
        'warning' => 'Questo non può essere annullato. Gli asset riassegnati erediteranno la categoria della modalità, il fieldset e le impostazioni di ammortamento.',
        'pick_target' => 'Quale modello vuoi mantenere?',
        'success' => 'Sono stati uniti :source_count modello(i) in ":target". :asset_count risorsa(e) è/sono stata/e riassegnata/e.',
    ],

];
