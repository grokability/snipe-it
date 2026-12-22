<?php

return [
    'nav_label' => 'MCP',
    'approved_oauth_clients' => '已批准的 OAuth 客户端',
    'pending_oauth_clients' => '待批准的 OAuth 客户端',
    'show_revoked_toggle_show' => '显示已撤销',
    'show_revoked_toggle_hide' => '隐藏已撤销',

    // Settings page.
    'settings_title' => '模型上下文协议（MCP）',
    'settings_intro' => 'OAuth clients that self-register via Dynamic Client Registration (DCR) will be visible in the pending queue if their redirect URL is not a loopback address (<code>localhost</code>, <code>127.0.0.1</code>) or a trusted URI scheme. Pending clients cannot complete an OAuth flow until you approve them. Admin-created clients and auto-approved registrations go straight to the Approved tab.',

    'trusted_schemes_label' => '受信任的自定义 URI 协议',
    'trusted_schemes_help' => 'Use this only if you have a mobile or desktop app that does OAuth with a custom URI scheme and intentionally requests tokens with no scopes. One scheme per line (for example: <code>com.example.myapp</code>). Lines starting with # are treated as comments.',
    'trusted_domains_label' => '受信任的重定向域名前缀',
    'trusted_domains_help' => 'Use this only if you run a first-party OAuth client (for example, an internal company web app) that does OAuth with an http(s) callback and intentionally requests tokens with no scopes. One http(s) prefix per line (for example: <code>https://client.example.com</code>). If you just want to skip the pending-approval queue for Claude or ChatGPT, use <strong>Auto-approved MCP Provider Hosts</strong> below. Lines starting with # are treated as comments.',
    'auto_approve_hosts_label' => 'Auto-approved MCP Provider Hosts',
    'auto_approve_hosts_help' => 'Use this for third-party MCP providers (like Claude or ChatGPT) that should skip the pending-approval queue. One http(s) prefix per line (for example: <code>https://claude.ai</code>). Tokens issued to clients from these hosts still require the normal <code>mcp:*</code> scopes to do anything. Lines starting with # are treated as comments.',
    'trusted_lists_saved' => '受信任列表已保存。',
    'trusted_list_not_string' => 'This list must be submitted as text.',
    'trusted_list_entry_invalid' => 'Line :line (":value") is not valid: :reason',
    'trusted_list_scheme_invalid' => 'URI scheme must be ASCII letters, digits, "+", "-", or "." starting with a letter (e.g. com.example.myapp). Leave off "://" and any path.',
    'trusted_list_url_unparseable' => 'Entry is not a parseable URL.',
    'trusted_list_url_scheme_required' => 'Entry must use http:// or https:// (other schemes belong in Trusted Custom URI Schemes).',
    'trusted_list_url_host_required' => 'Entry must include a host (e.g. https://client.example.com).',
    'trusted_list_url_no_query_or_fragment' => 'Entry must not include a query string or fragment.',

    // Pending queue.
    'pending_header' => '待批准的 OAuth 客户端',
    'pending_empty' => '没有等待批准的 OAuth 客户端。',
    'pending_col_name' => '客户端名称',
    'pending_col_redirect' => '重定向 URI',
    'pending_col_registered_ip' => '注册 IP',
    'pending_col_registered_at' => '注册时间',
    'pending_col_actions' => '操作',
    'pending_action_approve' => '批准',
    'pending_action_reject' => '拒绝',
    'pending_action_reject_reason_placeholder' => '拒绝原因（可选）',

    'approved_success' => 'OAuth 客户端已批准。',
    'rejected_success' => 'OAuth 客户端已拒绝。',
    'action_requires_superuser' => '只有超级用户才能批准或拒绝 OAuth 客户端。',
    'client_not_found' => '未找到该 OAuth 客户端。',

    // Reject modal.
    'reject_modal_title' => '拒绝 OAuth 客户端',
    'reject_modal_intro' => '拒绝该客户端将阻止其完成今后任何 OAuth 流程。如果该客户端是由合法用户注册的，请填写拒绝原因，以便其了解原因。',
    'reject_modal_reason_label' => '原因（可选）',

    // End-user-facing messages when a pending/rejected client's
    // authorize link is opened or token exchange is attempted.
    'client_not_approved_title' => 'OAuth 客户端未获批准',
    'client_not_approved_name' => '客户端名称：',
    'client_not_approved_redirect' => '重定向 URI：',
    'client_pending_message' => '此 OAuth 客户端正在等待管理员批准。如果您认为此应用应获批准，请联系您的 Snipe-IT 管理员。',
    'client_rejected_message' => '此 OAuth 客户端已被管理员拒绝，无法再使用。',

    // MCP consent screen callout + REST API rejection message.
    'consent_redirect_warning' => '授权后，您将被重定向到该地址。如果您不认识该地址，请勿继续。',
    'rest_api_rejects_mcp_only_token' => '此 OAuth 令牌仅限 MCP 使用，不能用于 REST API。',

    // AlertMenu entry.
    'alert_menu_pending_count_one' => '有 :count 个 OAuth 客户端待您批准',
    'alert_menu_pending_count_many' => '有 :count 个 OAuth 客户端待您批准',

    'dashboard_tile_label' => '待批准的 OAuth 客户端',

    // Email notification fired to active superusers when a new DCR-
    // registered client lands in the pending queue.
    'notify_pending_subject' => '有新的 OAuth 客户端待您批准',
    'notify_pending_greeting' => '您好,',
    'notify_pending_intro' => '有新的 OAuth 客户端已完成自行注册，正在等待您审核，审核通过后才能完成 OAuth 流程。',
    'notify_pending_client_name' => '客户端名称：',
    'notify_pending_redirect' => '重定向 URI：',
    'notify_pending_ip' => '注册来源 IP：',
    'notify_pending_action' => '审核待批准的客户端',
    'notify_pending_outro' => '如果您不认识此客户端，请在管理控制台中拒绝它。',

    // Email notification fired to other superusers when a peer has
    // just approved or rejected a pending client.
    'notify_action_approved_subject' => 'OAuth 客户端已获批准',
    'notify_action_rejected_subject' => 'OAuth 客户端已被拒绝',
    'notify_action_greeting' => '您好,',
    'notify_action_approved_intro' => ':actor 批准了一个待批准的 OAuth 客户端。',
    'notify_action_rejected_intro' => ':actor 拒绝了一个待批准的 OAuth 客户端。',
    'notify_action_client_name' => '客户端名称：',
    'notify_action_redirect' => '重定向 URI：',
    'notify_action_reason' => '原因：',
    'notify_action_action' => '审核 OAuth 客户端',
];
