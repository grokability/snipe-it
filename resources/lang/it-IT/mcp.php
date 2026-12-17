<?php

return [

    // -----------------------------------------------------------------
    // Generic errors
    // -----------------------------------------------------------------
    'not_authenticated' => 'Non autenticato',
    'unauthorized' => 'Non autorizzato',
    'scope_denied' => 'Questo token non dispone dell\'ambito :scope richiesto per questa azione',
    'scope_handshake_required' => 'Questo token non include alcun ambito MCP. Riautorizza il connettore e concedi almeno un ambito mcp:* prima di chiamare gli strumenti MCP.',
    'scope_session_description' => 'Apre una sessione MCP e rileva gli strumenti disponibili. NON concede il permesso di chiamare alcuno strumento. Per le chiamate agli strumenti sono necessari gli ambiti di capacità (read, write, ecc.).',
    'scope_read_description' => 'Visualizza beni, utenti, licenze e altri dati di inventario',
    'scope_write_description' => 'Crea o modifica elementi di inventario e i loro attributi',
    'scope_delete_description' => 'Elimina (soft-delete) elementi e ripristina quelli eliminati',
    'scope_checkout_description' => 'Assegna beni, accessori, componenti, consumabili e licenze a utenti, sedi o beni',
    'scope_checkin_description' => 'Restituisci beni, accessori, componenti e licenze',
    'scope_superadmin_description' => 'Gestisci i gruppi di permessi. Necessario per creare / aggiornare / eliminare gruppi e per visualizzarne l\'elenco',
    'id_or_name_required' => 'È richiesto id oppure name',
    'id_username_or_email_required' => 'Fornisci un id, un nome utente o un\'email',
    'provide_user_or_asset' => 'Fornisci assigned_to (ID utente) oppure asset_id',

    // -----------------------------------------------------------------
    // "Not found" errors
    // -----------------------------------------------------------------
    'object_not_found' => ':type specificato non trovato',
    'asset_not_found' => 'Bene non trovato',
    'user_not_found' => 'Utente non trovato',
    'accessory_not_found' => 'Accessorio non trovato',
    'accessory_checkout_not_found' => 'Record di assegnazione dell\'accessorio non trovato',
    'component_not_found' => 'Componente non trovato',
    'component_checkout_not_found' => 'Record di assegnazione del componente non trovato',
    'consumable_not_found' => 'Consumabile non trovato',
    'license_not_found' => 'Licenza non trovata',
    'license_seat_not_found' => 'Slot di licenza non trovato',
    'department_not_found' => 'Reparto non trovato',
    'company_not_found' => 'Azienda non trovata',
    'category_not_found' => 'Categoria non trovata',
    'manufacturer_not_found' => 'Produttore non trovato',
    'supplier_not_found' => 'Fornitore non trovato',
    'status_label_not_found' => 'Etichetta di stato non trovata',
    'location_not_found' => 'Sede non trovata',
    'asset_model_not_found' => 'Modello di bene non trovato',
    'depreciation_not_found' => 'Deprezzamento non trovato',
    'group_not_found' => 'Gruppo non trovato',
    'checkout_target_not_found' => ':type specificato non trovato',

    // -----------------------------------------------------------------
    // Business rule errors
    // -----------------------------------------------------------------
    'asset_not_available' => 'Il bene :asset_tag non è disponibile per l\'assegnazione',
    'asset_not_checked_out' => 'Il bene :asset_tag non è attualmente assegnato',
    'asset_not_deleted' => 'Il bene non è eliminato',
    'user_not_deleted' => 'L\'utente non è eliminato',
    'user_cannot_delete_self' => 'Non puoi eliminare il tuo account',
    'user_has_items' => 'L\'utente ha articoli assegnati e non può essere eliminato. Restituisci prima tutti gli articoli.',
    'cannot_edit_auth_fields' => 'Non hai il permesso di modificare i campi di autenticazione (nome utente, email, password, attivato) per questo utente',
    'username_taken' => 'Il nome utente :username è già in uso. Scegli un nome utente diverso.',
    'password_reset_sent' => 'Link per il reset della password inviato a :email',
    'password_reset_user_inactive' => 'L\'utente :username è inattivo e non può ricevere un\'email di reset della password',
    'password_reset_no_email' => 'L\'utente :username non ha un indirizzo email registrato',
    'password_reset_ldap_user' => 'L\'utente :username è gestito tramite LDAP e non può usare il reset della password',
    'password_reset_send_failed' => 'Invio dell\'email di reset della password non riuscito: :error',
    'invalid_permissions_format' => 'I permessi devono essere un oggetto JSON valido',
    'invalid_permission_key' => 'Chiave di permesso non valida: :key',
    'invalid_permission_value' => 'Il valore del permesso per :key deve essere 1 (concedi) o -1 (nega)',
    'superadmin_required_for_groups' => 'Solo i superadmin possono assegnare gruppi di permessi',
    'no_available_seats' => 'Nessuno slot disponibile per questa licenza',
    'no_free_seat' => 'Nessuno slot libero trovato per questa licenza',
    'seat_not_checked_out' => 'Questo slot non è attualmente assegnato',
    'no_units_available' => 'Nessuna unità di questo accessorio è disponibile per l\'assegnazione',
    'no_units_remaining' => 'Nessuna unità rimanente',
    'accessory_has_checkouts' => 'L\'accessorio ha unità assegnate e non può essere eliminato. Restituiscile prima.',
    'component_has_checkouts' => 'Il componente ha unità assegnate e non può essere eliminato. Restituiscile prima.',
    'consumable_has_checkouts' => 'Il consumabile ha articoli assegnati e non può essere eliminato',
    'license_has_seats_assigned' => 'La licenza ha slot attualmente assegnati e non può essere eliminata. Restituisci prima tutti gli slot.',
    'department_has_users' => 'Il reparto ha utenti assegnati e non può essere eliminato. Riassegna prima tutti gli utenti.',
    'location_has_child_locations' => 'La sede ha sedi figlie e non può essere eliminata',
    'location_has_users' => 'La sede ha utenti assegnati e non può essere eliminata',
    'status_label_has_assets' => 'L\'etichetta di stato ha beni assegnati e non può essere eliminata',
    'model_has_assets' => 'Il modello ha beni e non può essere eliminato',
    'bulk_confirm_count_required' => 'confirm_count è obbligatorio quando si elimina tramite filtro. Visualizza prima l\'anteprima del lotto con dry_run=true, poi richiama con il valore esatto di total_matched come confirm_count.',
    'bulk_confirm_count_mismatch' => 'confirm_count :expected non corrisponde al numero effettivo di righe :actual. Il risultato del filtro potrebbe essere cambiato dopo l\'anteprima. Riesegui con dry_run=true e riprova.',
    'bulk_batch_has_undeletable' => 'Il lotto include :count riga/righe che non possono essere eliminate (assegnate, con elementi figli, ecc.). Passa skip_undeletable=true per escluderle ed eliminare le altre, oppure rimuovi gli ostacoli e riprova.',
    'bulk_dry_run_summary' => 'Anteprima: :total riga/righe corrispondenti, :deletable verranno eliminate alla conferma. Nessuna modifica effettuata.',
    'bulk_delete_completed' => 'Eliminazione in blocco completata. :count riga/righe rimossa/e.',
    'bulk_delete_failed' => 'Eliminazione in blocco non riuscita e annullata. Motivo: :failures',

    // -----------------------------------------------------------------
    // Operation failures
    // -----------------------------------------------------------------
    'create_failed' => 'Creazione non riuscita: :error',
    'update_failed' => 'Aggiornamento non riuscito: :error',
    'update_no_fields' => 'Nessun campo aggiornabile è stato fornito',
    'delete_failed' => 'Eliminazione non riuscita',
    'delete_failed_error' => 'Eliminazione non riuscita: :error',
    'checkin_failed' => 'Restituzione non riuscita',
    'checkin_failed_error' => 'Restituzione non riuscita: :error',
    'checkout_failed' => 'Assegnazione fallita',
    'audit_failed' => 'Audit non riuscito: :error',
    'note_save_failed' => 'Salvataggio della nota non riuscito',
    'adjust_quantity_unsupported_item_type' => 'item_type deve essere uno di: :types',

    // -----------------------------------------------------------------
    // Asset messages
    // -----------------------------------------------------------------
    'asset_found' => 'Bene :asset_tag trovato',
    'asset_created' => 'Bene :asset_tag creato con successo',
    'asset_updated' => 'Bene :asset_tag aggiornato con successo',
    'asset_deleted' => 'Bene :asset_tag eliminato con successo',
    'asset_restored' => 'Bene :asset_tag ripristinato con successo',
    'asset_checked_out' => 'Bene :asset_tag assegnato con successo',
    'asset_checked_in' => 'Bene :asset_tag restituito con successo',
    'asset_audited' => 'Audit registrato per il bene :asset_tag',
    'note_added_to_asset' => 'Nota aggiunta al bene :asset_tag',
    'note_added_successfully' => 'Nota aggiunta con successo',

    // -----------------------------------------------------------------
    // User messages
    // -----------------------------------------------------------------
    'current_user' => 'Utente corrente: :username',
    'user_found' => 'Utente :username trovato',
    'user_created' => 'Utente :username creato con successo',
    'user_updated' => 'Utente :username aggiornato con successo',
    'user_deleted' => 'Utente :username eliminato con successo',
    'user_restored' => 'Utente :username ripristinato con successo',
    'two_factor_reset' => 'Autenticazione a due fattori reimpostata per :username',
    'user_assets_found' => 'Trovati :count beni per l\'utente :username',
    'user_permissions_found' => 'L\'utente :username ha :count permessi effettivi',
    'profile_updated' => 'Profilo aggiornato con successo',

    // -----------------------------------------------------------------
    // Accessory messages
    // -----------------------------------------------------------------
    'accessory_created' => 'Accessorio :name creato con successo',
    'accessory_updated' => 'Accessorio :name aggiornato con successo',
    'accessory_deleted' => 'Accessorio :name eliminato con successo',
    'accessory_checked_out' => 'Accessorio :name assegnato con successo',
    'accessory_checked_in' => 'Accessorio :name restituito con successo',

    // -----------------------------------------------------------------
    // Component messages
    // -----------------------------------------------------------------
    'component_created' => 'Componente :name creato con successo',
    'component_updated' => 'Componente :name aggiornato con successo',
    'component_deleted' => 'Componente :name eliminato con successo',
    'component_checked_out' => 'Componente :name assegnato al bene :asset_tag',
    'component_checked_in' => 'Componente :name restituito con successo',

    // -----------------------------------------------------------------
    // Consumable messages
    // -----------------------------------------------------------------
    'consumable_found' => 'Consumabile :name trovato',
    'consumable_created' => 'Consumabile :name creato con successo',
    'consumable_updated' => 'Consumabile :name aggiornato con successo',
    'consumable_deleted' => 'Consumabile :name eliminato con successo',
    'consumable_checked_out' => 'Consumabile :name assegnato a :username',
    'consumable_outstanding_consumed' => ':count distribuzione in sospeso di :name è stata segnata come consumata.|:count distribuzioni in sospeso di :name sono state segnate come consumate.',
    'consumable_no_outstanding_to_consume' => 'Il consumabile :name non ha distribuzioni in sospeso da segnare come consumate.',

    // -----------------------------------------------------------------
    // License messages
    // -----------------------------------------------------------------
    'license_found' => 'Licenza :name trovata',
    'license_created' => 'Licenza :name creata con successo',
    'license_updated' => 'Licenza :name aggiornata con successo',
    'license_deleted' => 'Licenza :name eliminata con successo',
    'license_seat_checked_out_user' => 'Slot di licenza assegnato all\'utente :username',
    'license_seat_checked_out_asset' => 'Slot di licenza assegnato al bene :asset_tag',
    'license_seat_checked_in' => 'Slot di licenza :id restituito con successo',

    // -----------------------------------------------------------------
    // Department messages
    // -----------------------------------------------------------------
    'department_created' => 'Reparto :name creato con successo',
    'department_updated' => 'Reparto :name aggiornato con successo',
    'department_deleted' => 'Reparto :name eliminato con successo',

    // -----------------------------------------------------------------
    // Company messages
    // -----------------------------------------------------------------
    'company_found' => 'Azienda :name trovata',
    'company_created' => 'Azienda :name creata con successo',
    'company_updated' => 'Azienda :name aggiornata con successo',
    'company_deleted' => 'Azienda :name eliminata con successo',

    // -----------------------------------------------------------------
    // Category messages
    // -----------------------------------------------------------------
    'category_found' => 'Categoria :name trovata',
    'category_created' => 'Categoria :name creata con successo',
    'category_updated' => 'Categoria :name aggiornata con successo',
    'category_deleted' => 'Categoria :name eliminata con successo',
    'category_delete_failed' => 'La categoria non può essere eliminata: :error',

    // -----------------------------------------------------------------
    // Manufacturer messages
    // -----------------------------------------------------------------
    'manufacturer_found' => 'Produttore :name trovato',
    'manufacturer_created' => 'Produttore :name creato con successo',
    'manufacturer_updated' => 'Produttore :name aggiornato con successo',
    'manufacturer_deleted' => 'Produttore :name eliminato con successo',

    // -----------------------------------------------------------------
    // Supplier messages
    // -----------------------------------------------------------------
    'supplier_found' => 'Fornitore :name trovato',
    'supplier_created' => 'Fornitore :name creato con successo',
    'supplier_updated' => 'Fornitore :name aggiornato con successo',
    'supplier_deleted' => 'Fornitore :name eliminato con successo',

    // -----------------------------------------------------------------
    // Status label messages
    // -----------------------------------------------------------------
    'status_label_found' => 'Etichetta di stato :name trovata',
    'status_label_created' => 'Etichetta di stato :name creata con successo',
    'status_label_updated' => 'Etichetta di stato :name aggiornata con successo',
    'status_label_deleted' => 'Etichetta di stato :name eliminata con successo',

    // -----------------------------------------------------------------
    // Location messages
    // -----------------------------------------------------------------
    'location_found' => 'Sede :name trovata',
    'location_created' => 'Sede :name creata con successo',
    'location_updated' => 'Sede :name aggiornata con successo',
    'location_deleted' => 'Sede :name eliminata con successo',

    // -----------------------------------------------------------------
    // Asset model messages
    // -----------------------------------------------------------------
    'asset_model_found' => 'Modello di bene :name trovato',
    'asset_model_created' => 'Modello di bene :name creato con successo',
    'asset_model_updated' => 'Modello di bene :name aggiornato con successo',
    'asset_model_deleted' => 'Modello di bene :name eliminato con successo',

    // -----------------------------------------------------------------
    // Depreciation messages
    // -----------------------------------------------------------------
    'depreciation_found' => 'Deprezzamento :name trovato',
    'depreciation_created' => 'Deprezzamento :name creato con successo',
    'depreciation_updated' => 'Deprezzamento :name aggiornato con successo',
    'depreciation_deleted' => 'Deprezzamento :name eliminato con successo',

    // -----------------------------------------------------------------
    // Group messages
    // -----------------------------------------------------------------
    'group_found' => 'Gruppo :name trovato',
    'group_created' => 'Gruppo :name creato con successo',
    'group_updated' => 'Gruppo :name aggiornato con successo',
    'group_deleted' => 'Gruppo :name eliminato con successo',

    // -----------------------------------------------------------------
    // Maintenance messages
    // -----------------------------------------------------------------
    'maintenance_created' => 'Manutenzione :name creata con successo',
    'maintenance_already_completed' => 'La manutenzione :name era già stata completata il :completed_at',

    // -----------------------------------------------------------------
    // List messages
    // -----------------------------------------------------------------
    'list_assets' => 'Trovati :total beni, ne vengono restituiti :count',
    'list_users' => 'Trovati :total utenti, ne vengono restituiti :count',
    'list_consumables' => 'Trovati :total consumabili, ne vengono restituiti :count',
    'list_licenses' => 'Trovate :total licenze, ne vengono restituite :count',
    'list_companies' => 'Trovate :total aziende, ne vengono restituite :count',
    'list_categories' => 'Trovate :total categorie, ne vengono restituite :count',
    'list_manufacturers' => 'Trovati :total produttori, ne vengono restituiti :count',
    'list_suppliers' => 'Trovati :total fornitori, ne vengono restituiti :count',
    'list_status_labels' => 'Trovate :total etichette di stato, ne vengono restituite :count',
    'list_locations' => 'Trovate :total sedi, ne vengono restituite :count',
    'list_asset_models' => 'Trovati :total modelli di bene, ne vengono restituiti :count',
    'list_depreciations' => 'Trovati :total deprezzamenti, ne vengono restituiti :count',
    'list_groups' => 'Trovati :total gruppi, ne vengono restituiti :count',
    'list_maintenances' => 'Trovate :total manutenzioni, ne vengono restituite :count',
    'list_activity' => 'Trovate :total voci del registro attività, ne vengono restituite :count',
    'list_accessories' => 'Trovati :total accessori, ne vengono restituiti :count',
    'list_maintenance_types' => 'Trovati :total tipi di manutenzione, ne vengono restituiti :count',
    'maintenance_type_created' => 'Tipo di manutenzione :name creato.',
    'find_similar_models_identifier_required' => 'Fornisci model_id oppure model_name per identificare il modello di bene di origine.',
    'find_similar_models_summary' => 'Valutati :total candidati simili a :source, vengono restituiti i primi :count.',

    // -----------------------------------------------------------------
    // Upload tools
    // -----------------------------------------------------------------
    'id_or_asset_tag_required' => 'È richiesto id oppure asset_tag per identificare il bene.',
    'upload_image_decode_failed' => 'Impossibile decodificare image_base64. Verifica che la stringa sia un base64 valido.',
    'upload_image_tempfile_failed' => 'Impossibile preparare l\'immagine caricata in un file temporaneo sul server.',
    'upload_image_save_failed' => 'Impossibile allegare l\'immagine. Motivo: :error',
    'upload_image_success' => 'Immagine allegata al bene :asset_tag.',
    'list_asset_notes' => 'Trovate :total note per il bene :asset_tag, ne vengono restituite :count',
    'list_uploads' => 'Trovati :total file caricati per :type, ne vengono restituiti :count',
    'list_history' => 'Trovate :total voci di cronologia per :type, ne vengono restituite :count',

    // -----------------------------------------------------------------
    // Offboard user tool
    // -----------------------------------------------------------------
    'offboard_identifier_required' => 'Fornisci username oppure first_name più last_name per identificare l\'utente da offboardare.',
    'offboard_ambiguous_user' => 'Più di un utente corrisponde al nome fornito. Chiedi all\'amministratore quale utente offboardare e richiama questo strumento con il suo nome utente.',
    'offboard_dry_run_message' => 'Solo anteprima. Nessuna modifica effettuata. Richiama questo strumento con dry_run=false per eseguire.',
    'offboard_dry_run_summary' => 'Anteprima offboarding per :username: verrebbero rilasciati :assets beni, :accessories accessori, :seats slot di licenza.',
    'offboard_completed_message' => 'Offboarding completato per :username. L\'account utente è stato eliminato (soft-delete).',
    'offboard_completed_summary' => 'Offboarding di :username: rilasciati :assets beni, :accessories accessori, :seats slot di licenza, utente eliminato (soft-delete).',
    'offboard_failed' => 'Offboarding non riuscito e annullato. Motivo: :failures',
    'offboard_cross_company_blocked' => 'Impossibile eseguire l\'offboarding di :username perché appartiene a una o più aziende a cui non hai accesso. Un superuser deve eseguire l\'offboarding di questo utente per evitare assegnazioni orfane tra aziende.',
    'fk_not_found' => 'Nessun record trovato corrispondente a :field = ":value". Passa il nome corretto oppure usa la variante _id di :field con un ID numerico.',
    'fk_ambiguous' => 'Più di un record corrisponde a :field = ":value". Passa invece l\'ID numerico :id_field per disambiguare.',

    // -----------------------------------------------------------------
    // Transfer user assets tool
    // -----------------------------------------------------------------
    'transfer_identifier_required' => 'Fornisci username oppure first_name più last_name per l\'utente :side.',
    'transfer_user_not_found' => 'Nessun utente corrisponde agli identificativi forniti per l\'utente :side.',
    'transfer_ambiguous_user' => 'Più di un utente corrisponde agli identificativi :side. Chiedi all\'amministratore quale utente usare e richiama questo strumento con il suo nome utente.',
    'transfer_same_user' => 'L\'utente di origine e quello di destinazione devono essere diversi.',
    'transfer_dry_run_message' => 'Solo anteprima. Nessuna modifica effettuata. Richiama questo strumento con dry_run=false per eseguire.',
    'transfer_dry_run_summary' => 'Anteprima trasferimento da :from a :to: verrebbero spostati :assets beni, :accessories accessori, :seats slot di licenza.',
    'transfer_completed_message' => 'Trasferimento completato da :from a :to.',
    'transfer_completed_summary' => 'Trasferimento da :from a :to: spostati :assets beni, :accessories accessori, :seats slot di licenza.',
    'transfer_non_reassignable_prompt' => ':count slot di licenza non possono essere trasferiti perché la licenza è contrassegnata come non riassegnabile (:names). Vuoi restituirli invece? Una volta restituiti, questi slot restano non disponibili e non possono essere assegnati a nessun altro. Richiama questo strumento con checkin_non_reassignable_seats=true per restituirli, oppure =false per lasciarli all\'utente di origine.',
    'transfer_checked_in_suffix' => ':count slot di licenza non riassegnabili sono stati restituiti. Restano non disponibili: :names',
    'transfer_skipped_suffix' => ':count slot di licenza non riassegnabili sono stati lasciati all\'utente di origine: :names',
    'transfer_failed' => 'Trasferimento non riuscito e annullato. Motivo: :failures',

];
