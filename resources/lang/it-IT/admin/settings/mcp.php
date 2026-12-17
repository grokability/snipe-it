<?php

return [
    'nav_label' => 'MCP',
    'approved_oauth_clients' => 'Client OAuth approvati',
    'pending_oauth_clients' => 'Client OAuth in attesa',
    'show_revoked_toggle_show' => 'Mostra revocati',
    'show_revoked_toggle_hide' => 'Nascondi revocati',

    // Settings page.
    'settings_title' => 'Model Context Protocol (MCP)',
    'settings_intro' => 'I client OAuth che si auto-registrano tramite Dynamic Client Registration (DCR) saranno visibili nella coda in attesa se il loro URL di reindirizzamento non è un indirizzo loopback (<code>localhost</code>, <code>127.0.0.1</code>) o uno schema URI attendibile. I client in attesa non possono completare un flusso OAuth finché non li approvi. I client creati dall\'amministratore e le registrazioni approvate automaticamente vanno direttamente nella scheda Approvati.',

    'trusted_schemes_label' => 'Schemi URI personalizzati attendibili',
    'trusted_schemes_help' => 'Usa questa opzione solo se hai un\'app mobile o desktop che esegue OAuth con uno schema URI personalizzato e richiede intenzionalmente token senza ambiti. Uno schema per riga (ad esempio: <code>com.example.myapp</code>). Le righe che iniziano con # sono trattate come commenti.',
    'trusted_domains_label' => 'Prefissi di dominio di reindirizzamento attendibili',
    'trusted_domains_help' => 'Usa questa opzione solo se gestisci un client OAuth proprietario (ad esempio un\'app web aziendale interna) che esegue OAuth con un callback http(s) e richiede intenzionalmente token senza ambiti. Un prefisso http(s) per riga (ad esempio: <code>https://client.example.com</code>). Se vuoi solo saltare la coda di approvazione per Claude o ChatGPT, usa <strong>Host provider MCP approvati automaticamente</strong> qui sotto. Le righe che iniziano con # sono trattate come commenti.',
    'auto_approve_hosts_label' => 'Host provider MCP approvati automaticamente',
    'auto_approve_hosts_help' => 'Usa questa opzione per i provider MCP di terze parti (come Claude o ChatGPT) che devono saltare la coda di approvazione. Un prefisso http(s) per riga (ad esempio: <code>https://claude.ai</code>). I token emessi ai client di questi host richiedono comunque i normali ambiti <code>mcp:*</code> per poter fare qualcosa. Le righe che iniziano con # sono trattate come commenti.',
    'trusted_lists_saved' => 'Elenchi attendibili salvati.',
    'trusted_list_not_string' => 'Questo elenco deve essere inviato come testo.',
    'trusted_list_entry_invalid' => 'La riga :line (":value") non è valida: :reason',
    'trusted_list_scheme_invalid' => 'Lo schema URI deve essere composto da lettere ASCII, cifre, "+", "-" o "." e iniziare con una lettera (ad es. com.example.myapp). Ometti "://" e qualsiasi percorso.',
    'trusted_list_url_unparseable' => 'La voce non è un URL analizzabile.',
    'trusted_list_url_scheme_required' => 'La voce deve usare http:// o https:// (gli altri schemi vanno in Schemi URI personalizzati attendibili).',
    'trusted_list_url_host_required' => 'La voce deve includere un host (ad es. https://client.example.com).',
    'trusted_list_url_no_query_or_fragment' => 'La voce non deve includere una stringa di query o un frammento.',

    // Pending queue.
    'pending_header' => 'Client OAuth in attesa',
    'pending_empty' => 'Nessun client OAuth è in attesa di approvazione.',
    'pending_col_name' => 'Nome client',
    'pending_col_redirect' => 'URI di reindirizzamento',
    'pending_col_registered_ip' => 'IP di registrazione',
    'pending_col_registered_at' => 'Registrato',
    'pending_col_actions' => 'Azioni',
    'pending_action_approve' => 'Approva',
    'pending_action_reject' => 'Rifiuta',
    'pending_action_reject_reason_placeholder' => 'Motivo facoltativo del rifiuto',

    'approved_success' => 'Client OAuth approvato.',
    'rejected_success' => 'Client OAuth rifiutato.',
    'action_requires_superuser' => 'Solo i superuser possono approvare o rifiutare i client OAuth.',
    'client_not_found' => 'Client OAuth non trovato.',

    // Reject modal.
    'reject_modal_title' => 'Rifiuta client OAuth',
    'reject_modal_intro' => 'Rifiutare il client gli impedirà di completare qualsiasi flusso OAuth futuro. Se il client è stato registrato da una persona legittima, aggiungi il motivo del rifiuto così saprà perché.',
    'reject_modal_reason_label' => 'Motivo (facoltativo)',

    // End-user-facing messages when a pending/rejected client's
    // authorize link is opened or token exchange is attempted.
    'client_not_approved_title' => 'Client OAuth non approvato',
    'client_not_approved_name' => 'Nome client:',
    'client_not_approved_redirect' => 'URI di reindirizzamento:',
    'client_pending_message' => 'Questo client OAuth è in attesa di approvazione da parte dell\'amministratore. Contatta il tuo amministratore Snipe-IT se ti aspettavi che questa app fosse approvata.',
    'client_rejected_message' => 'Questo client OAuth è stato rifiutato dall\'amministratore e non può più essere usato.',

    // MCP consent screen callout + REST API rejection message.
    'consent_redirect_warning' => 'Dopo l\'autorizzazione verrai reindirizzato a questo indirizzo. Se non lo riconosci, NON continuare.',
    'rest_api_rejects_mcp_only_token' => 'Questo token OAuth è limitato all\'uso con MCP e non può essere usato con l\'API REST.',

    // AlertMenu entry.
    'alert_menu_pending_count_one' => ':count client OAuth è in attesa della tua approvazione',
    'alert_menu_pending_count_many' => ':count client OAuth sono in attesa della tua approvazione',

    'dashboard_tile_label' => 'Client OAuth in attesa',

    // Email notification fired to active superusers when a new DCR-
    // registered client lands in the pending queue.
    'notify_pending_subject' => 'Un nuovo client OAuth è in attesa della tua approvazione',
    'notify_pending_greeting' => 'Salve,',
    'notify_pending_intro' => 'Un nuovo client OAuth si è auto-registrato ed è in attesa della tua revisione prima di poter completare un flusso OAuth.',
    'notify_pending_client_name' => 'Nome client:',
    'notify_pending_redirect' => 'URI di reindirizzamento:',
    'notify_pending_ip' => 'Registrato dall\'IP:',
    'notify_pending_action' => 'Rivedi i client in attesa',
    'notify_pending_outro' => 'Se non riconosci questo client, rifiutalo nella console di amministrazione.',

    // Email notification fired to other superusers when a peer has
    // just approved or rejected a pending client.
    'notify_action_approved_subject' => 'Un client OAuth è stato approvato',
    'notify_action_rejected_subject' => 'Un client OAuth è stato rifiutato',
    'notify_action_greeting' => 'Salve,',
    'notify_action_approved_intro' => ':actor ha approvato un client OAuth in attesa.',
    'notify_action_rejected_intro' => ':actor ha rifiutato un client OAuth in attesa.',
    'notify_action_client_name' => 'Nome client:',
    'notify_action_redirect' => 'URI di reindirizzamento:',
    'notify_action_reason' => 'Motivo:',
    'notify_action_action' => 'Rivedi i client OAuth',
];
