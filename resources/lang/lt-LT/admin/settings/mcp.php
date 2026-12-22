<?php

return [
    'nav_label' => 'MCP',
    'approved_oauth_clients' => 'Patvirtinti OAuth klientai',
    'pending_oauth_clients' => 'Laukiantys OAuth klientai',
    'show_revoked_toggle_show' => 'Rodyti atšauktus',
    'show_revoked_toggle_hide' => 'Slėpti atšauktus',

    // Settings page.
    'settings_title' => 'Model Context Protocol (MCP)',
    'settings_intro' => 'OAuth clients that self-register via Dynamic Client Registration (DCR) will be visible in the pending queue if their redirect URL is not a loopback address (<code>localhost</code>, <code>127.0.0.1</code>) or a trusted URI scheme. Pending clients cannot complete an OAuth flow until you approve them. Admin-created clients and auto-approved registrations go straight to the Approved tab.',

    'trusted_schemes_label' => 'Trusted Custom URI Schemes',
    'trusted_schemes_help' => 'Use this only if you have a mobile or desktop app that does OAuth with a custom URI scheme and intentionally requests tokens with no scopes. One scheme per line (for example: <code>com.example.myapp</code>). Lines starting with # are treated as comments.',
    'trusted_domains_label' => 'Trusted Redirect Domain Prefixes',
    'trusted_domains_help' => 'Use this only if you run a first-party OAuth client (for example, an internal company web app) that does OAuth with an http(s) callback and intentionally requests tokens with no scopes. One http(s) prefix per line (for example: <code>https://client.example.com</code>). If you just want to skip the pending-approval queue for Claude or ChatGPT, use <strong>Auto-approved MCP Provider Hosts</strong> below. Lines starting with # are treated as comments.',
    'auto_approve_hosts_label' => 'Auto-approved MCP Provider Hosts',
    'auto_approve_hosts_help' => 'Use this for third-party MCP providers (like Claude or ChatGPT) that should skip the pending-approval queue. One http(s) prefix per line (for example: <code>https://claude.ai</code>). Tokens issued to clients from these hosts still require the normal <code>mcp:*</code> scopes to do anything. Lines starting with # are treated as comments.',
    'trusted_lists_saved' => 'Trusted lists saved.',
    'trusted_list_not_string' => 'This list must be submitted as text.',
    'trusted_list_entry_invalid' => 'Line :line (":value") is not valid: :reason',
    'trusted_list_scheme_invalid' => 'URI scheme must be ASCII letters, digits, "+", "-", or "." starting with a letter (e.g. com.example.myapp). Leave off "://" and any path.',
    'trusted_list_url_unparseable' => 'Entry is not a parseable URL.',
    'trusted_list_url_scheme_required' => 'Entry must use http:// or https:// (other schemes belong in Trusted Custom URI Schemes).',
    'trusted_list_url_host_required' => 'Entry must include a host (e.g. https://client.example.com).',
    'trusted_list_url_no_query_or_fragment' => 'Entry must not include a query string or fragment.',

    // Pending queue.
    'pending_header' => 'Laukiantys OAuth klientai',
    'pending_empty' => 'Nėra OAuth klientų, laukiančių patvirtinimo.',
    'pending_col_name' => 'Kliento pavadinimas',
    'pending_col_redirect' => 'Nukreipimo adresas (URI)',
    'pending_col_registered_ip' => 'Registruotas IP',
    'pending_col_registered_at' => 'Registruota',
    'pending_col_actions' => 'Veiksmai',
    'pending_action_approve' => 'Patvirtinti',
    'pending_action_reject' => 'Atmesti',
    'pending_action_reject_reason_placeholder' => 'Optional reason for the rejection',

    'approved_success' => 'OAuth klientas patvirtintas.',
    'rejected_success' => 'OAuth klientas atmestas.',
    'action_requires_superuser' => 'Only superusers can approve or reject OAuth clients.',
    'client_not_found' => 'Tokio OAuth kliento rasti nepavyko.',

    // Reject modal.
    'reject_modal_title' => 'Atmesti OAuth klientą',
    'reject_modal_intro' => 'Rejecting the client will block it from completing any future OAuth flow. If the client was registered by someone legitimate, add the rejection reason so they know why.',
    'reject_modal_reason_label' => 'Priežastis (nebūtina)',

    // End-user-facing messages when a pending/rejected client's
    // authorize link is opened or token exchange is attempted.
    'client_not_approved_title' => 'OAuth klientas nepatvirtintas',
    'client_not_approved_name' => 'Kliento pavadinimas:',
    'client_not_approved_redirect' => 'Nukreipimo adresas (URI):',
    'client_pending_message' => 'This OAuth client is awaiting administrator approval. Contact your Snipe-IT administrator if you expected this app to be approved.',
    'client_rejected_message' => 'This OAuth client has been rejected by the administrator and can no longer be used.',

    // MCP consent screen callout + REST API rejection message.
    'consent_redirect_warning' => 'After you authorize, you will be redirected to this address. If you do not recognize it, do NOT continue.',
    'rest_api_rejects_mcp_only_token' => 'This OAuth token is scoped for MCP use only and cannot be used against the REST API.',

    // AlertMenu entry.
    'alert_menu_pending_count_one' => 'OAuth klientas (:count) laukia jūsų patvirtinimo',
    'alert_menu_pending_count_many' => 'OAuth klientai (:count) laukia jūsų patvirtinimo',

    'dashboard_tile_label' => 'Laukiantys OAuth klientai',

    // Email notification fired to active superusers when a new DCR-
    // registered client lands in the pending queue.
    'notify_pending_subject' => 'Naujas OAuth klientas laukia jūsų patvirtinimo',
    'notify_pending_greeting' => 'Sveiki,',
    'notify_pending_intro' => 'A new OAuth client has self-registered and is waiting on your review before it can complete an OAuth flow.',
    'notify_pending_client_name' => 'Kliento pavadinimas:',
    'notify_pending_redirect' => 'Nukreipimo adresas (URI):',
    'notify_pending_ip' => 'Registruota iš IP:',
    'notify_pending_action' => 'Peržiūrėti laukiančius klientus',
    'notify_pending_outro' => 'Jei neatpažįstate šio kliento, atmeskite jį administratoriaus konsolėje.',

    // Email notification fired to other superusers when a peer has
    // just approved or rejected a pending client.
    'notify_action_approved_subject' => 'OAuth klientas buvo patvirtintas',
    'notify_action_rejected_subject' => 'OAuth klientas buvo atmestas',
    'notify_action_greeting' => 'Sveiki,',
    'notify_action_approved_intro' => ':actor patvirtino laukiantį OAuth klientą.',
    'notify_action_rejected_intro' => ':actor atmetė laukiantį OAuth klientą.',
    'notify_action_client_name' => 'Kliento pavadinimas:',
    'notify_action_redirect' => 'Nukreipimo adresas (URI):',
    'notify_action_reason' => 'Priežastis:',
    'notify_action_action' => 'Peržiūrėti OAuth klientus',
];
