<?php

return [

    'does_not_exist' => 'Il dipartimento non esiste.',
    'department_already_exists' => 'C\'è già un reparto con quel nome in questa Sede aziendale. Al limite scegli un nome più specifico per questo reparto. ',
    'assoc_users' => 'Questo reparto è attualmente associato a almeno un utente e non può essere eliminato. Aggiorna i tuoi utenti per non fare più riferimento a questo reparto e riprovare.',
    'create' => [
        'error' => 'Il reparto non è stato creato, riprova.',
        'success' => 'Dipartimento creato con successo.',
    ],
    'update' => [
        'error' => 'Dipartimento non è stato aggiornato, riprova',
        'success' => 'Dipartimento aggiornato con successo.',
    ],
    'delete' => [
        'confirm' => 'Sei sicuro di voler eliminare questo reparto?',
        'error' => 'Si è verificato un problema eliminando il reparto. Riprova.',
        'success' => 'Il reparto è stato eliminato correttamente.',
        'bulk_success' => 'Reparto eliminato con successo.|:count reparti sono stati eliminati con successo.',
        'partial_success' => 'Reparto eliminato con successo. Vedi ulteriori informazioni di seguito. | :count reparti sono stati eliminati con successo. Vedi ulteriori informazioni di seguito.',
    ],

];
