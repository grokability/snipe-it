<?php

return [

    'does_not_exist' => 'La Sede non esiste.',
    'assoc_users' => 'Questa Sede al momento non è eliminabile, perché vi sono registrati almeno un oggetto o un utente, o ha Beni assegnati, o è la sede "madre" di un\'altra sede. Aggiorna i dati in modo che non facciano più riferimento a questa sede, e riprova. ',
    'assoc_assets' => 'Questa Sede è associata ad almeno un prodotto e non può essere cancellata. Si prega di aggiornare i vostri prodotti di riferimento e riprovare. ',
    'assoc_child_loc' => 'La Sede contiene almeno un\'altra Sede, pertanto non può essere eliminata. Aggiorna le Sedi in modo che non siano parte di questa Sede e riprova. ',
    'assigned_assets' => 'Beni Assegnati',
    'current_location' => 'Sede attuale',
    'deleted_warning' => 'Questa Sede è stata eliminata. Prima di provare a fare modifiche, ricorda di ripristinarla.',

    'create' => [
        'error' => 'La Sede non è stata creata, si prega di riprovare.',
        'success' => 'Sede creata con successo.',
    ],

    'update' => [
        'error' => 'La Sede non è stata aggiornata, si prega di riprovare',
        'success' => 'Sede aggiornata con successo.',
    ],

    'restore' => [
        'error' => 'La Sede non è stata ripristinata, si prega di riprovare',
        'success' => 'La Sede è stata ripristinata con successo.',
    ],

    'delete' => [
        'confirm' => 'Sei sicuro di voler cancellare questa Sede?',
        'error' => 'C\'è stato un problema nell\'eliminare la Sede. Riprova.',
        'success' => 'Sede eliminata con successo.',
    ],

    'bulkedit' => [
        'error' => 'Nessun campo è stato modificato, quindi niente è stato aggiornato.',
        'success' => 'Posizione aggiornata correttamente.|:count posizioni aggiornate correttamente.',
        'warn' => 'Modifica i campi sottostanti per aggiornare questa sede. I campi lasciati vuoti non subiranno modifiche.|Modifica i campi sottostanti per aggiornare tutte le :count sedi selezionate. I campi lasciati vuoti non subiranno modifiche in nessuna di esse.',
        'show_selected' => '1 località selezionata|:count località selezionate',
        'company_scope_mismatch_partial' => 'La società non è stata modificata in 1 sede perché gli elementi o gli utenti presenti in tale sede appartengono a società diverse. È necessario prima aggiornarli o spostarli.|La società non è stata modificata in :count sedi perché gli elementi o gli utenti presenti in tali sedi appartengono a società diverse. È necessario prima aggiornarli o spostarli.',
        'company_scope_mismatch_all' => 'Nessuna sede è stata riassegnata. L\'azienda richiesta non corrisponde ad articoli o utenti presenti nella sede selezionata.|Nessuna sede è stata riassegnata. L\'azienda richiesta non corrisponde ad articoli o utenti presenti in nessuna delle :count sedi selezionate.',
        'parent_company_mismatch_partial' => 'L\'entità madre o la società non è stata modificata per 1 sede, poiché ciò comporterebbe l\'appartenenza della sede a una società diversa da quella della sua entità madre.|L\'entità madre o la società non è stata modificata per :count sedi, poiché ciò comporterebbe l\'appartenenza di tali sedi a una società diversa da quella della loro entità madre.',
        'parent_company_mismatch_all' => 'Nessuna modifica è stata salvata. L\'entità padre o la società richiesta farebbe sì che la sede si trovi in ​​una società diversa da quella della sua entità padre.|Nessuna modifica è stata salvata. L\'entità padre o la società richiesta farebbe sì che ciascuna delle :count sedi selezionate si trovi in ​​una società diversa da quella della propria entità padre.',
    ],

];
