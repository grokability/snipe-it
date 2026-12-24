<?php

return [
    'nav_label' => 'MCP',
    'approved_oauth_clients' => '已核准的 OAuth 用戶端',
    'pending_oauth_clients' => '待核准的 OAuth 用戶端',
    'show_revoked_toggle_show' => '顯示已撤銷',
    'show_revoked_toggle_hide' => '隱藏已撤銷',

    // Settings page.
    'settings_title' => 'Model Context Protocol（MCP）',
    'settings_intro' => '透過動態用戶端註冊（DCR）自行註冊的 OAuth 用戶端，如果其重新導向 URL 不是迴路位址（<code>localhost</code>、<code>127.0.0.1</code>）或信任的 URI 配置，將會出現在待核准佇列中。待核准用戶端在您核准之前無法完成 OAuth 流程。管理員建立的用戶端與自動核准的註冊會直接進入「已核准」分頁。',

    'trusted_schemes_label' => '信任的自訂 URI 配置',
    'trusted_schemes_help' => '僅在您有使用自訂 URI 配置進行 OAuth、並有意要求無權限範圍權杖的行動或桌面應用程式時才使用此功能。每行一個配置（例如：<code>com.example.myapp</code>）。以 # 開頭的行會被視為註解。',
    'trusted_domains_label' => '信任的重新導向網域前綴',
    'trusted_domains_help' => '僅在您執行第一方 OAuth 用戶端（例如公司內部網頁應用程式），該用戶端使用 http(s) 回呼進行 OAuth 並有意要求無權限範圍權杖時，才使用此功能。每行一個 http(s) 前綴（例如：<code>https://client.example.com</code>）。如果您只是想為 Claude 或 ChatGPT 跳過待核准佇列，請使用下方的<strong>自動核准的 MCP 提供者主機</strong>。以 # 開頭的行會被視為註解。',
    'auto_approve_hosts_label' => '自動核准的 MCP 提供者主機',
    'auto_approve_hosts_help' => '將此功能用於應跳過待核准佇列的第三方 MCP 提供者（例如 Claude 或 ChatGPT）。每行一個 http(s) 前綴（例如：<code>https://claude.ai</code>）。發給來自這些主機用戶端的權杖，仍需要一般的 <code>mcp:*</code> 權限範圍才能執行任何操作。以 # 開頭的行會被視為註解。',
    'trusted_lists_saved' => '信任清單已儲存。',
    'trusted_list_not_string' => '此清單必須以文字形式提交。',
    'trusted_list_entry_invalid' => '第 :line 行（「:value」）無效：:reason',
    'trusted_list_scheme_invalid' => 'URI 配置必須是以字母開頭的 ASCII 字母、數字、「+」、「-」或「.」（例如 com.example.myapp）。請省略「://」與任何路徑。',
    'trusted_list_url_unparseable' => '項目不是可解析的 URL。',
    'trusted_list_url_scheme_required' => '項目必須使用 http:// 或 https://（其他配置屬於「信任的自訂 URI 配置」）。',
    'trusted_list_url_host_required' => '項目必須包含主機（例如 https://client.example.com）。',
    'trusted_list_url_no_query_or_fragment' => '項目不得包含查詢字串或片段。',

    // Pending queue.
    'pending_header' => '待核准的 OAuth 用戶端',
    'pending_empty' => '沒有等待核准的 OAuth 用戶端。',
    'pending_col_name' => '用戶端名稱',
    'pending_col_redirect' => '重新導向 URI',
    'pending_col_registered_ip' => '註冊 IP',
    'pending_col_registered_at' => '註冊時間',
    'pending_col_actions' => '操作',
    'pending_action_approve' => '核准',
    'pending_action_reject' => '拒絕',
    'pending_action_reject_reason_placeholder' => '拒絕原因（選填）',

    'approved_success' => 'OAuth 用戶端已核准。',
    'rejected_success' => 'OAuth 用戶端已拒絕。',
    'action_requires_superuser' => '僅超級使用者可核准或拒絕 OAuth 用戶端。',
    'client_not_found' => '找不到該 OAuth 用戶端。',

    // Reject modal.
    'reject_modal_title' => '拒絕 OAuth 用戶端',
    'reject_modal_intro' => '拒絕該用戶端將封鎖其完成任何未來的 OAuth 流程。如果該用戶端是由合法人員註冊的，請加上拒絕原因，讓他們知道原因。',
    'reject_modal_reason_label' => '原因（選填）',

    // End-user-facing messages when a pending/rejected client's
    // authorize link is opened or token exchange is attempted.
    'client_not_approved_title' => 'OAuth 用戶端未核准',
    'client_not_approved_name' => '用戶端名稱：',
    'client_not_approved_redirect' => '重新導向 URI：',
    'client_pending_message' => '此 OAuth 用戶端正在等待管理員核准。如果您預期此應用程式應已獲核准，請聯絡您的 Snipe-IT 管理員。',
    'client_rejected_message' => '此 OAuth 用戶端已被管理員拒絕，無法再使用。',

    // MCP consent screen callout + REST API rejection message.
    'consent_redirect_warning' => '授權後，您將被重新導向至此位址。如果您不認得它，請勿繼續。',
    'rest_api_rejects_mcp_only_token' => '此 OAuth 權杖的權限範圍僅供 MCP 使用，無法用於 REST API。',

    // AlertMenu entry.
    'alert_menu_pending_count_one' => ':count 個 OAuth 用戶端正在等待您的核准',
    'alert_menu_pending_count_many' => ':count 個 OAuth 用戶端正在等待您的核准',

    'dashboard_tile_label' => '待核准的 OAuth 用戶端',

    // Email notification fired to active superusers when a new DCR-
    // registered client lands in the pending queue.
    'notify_pending_subject' => '有新的 OAuth 用戶端正在等待您的核准',
    'notify_pending_greeting' => '您好，',
    'notify_pending_intro' => '有新的 OAuth 用戶端已自行註冊，正在等待您的審查，之後才能完成 OAuth 流程。',
    'notify_pending_client_name' => '用戶端名稱：',
    'notify_pending_redirect' => '重新導向 URI：',
    'notify_pending_ip' => '註冊來源 IP：',
    'notify_pending_action' => '審查待核准用戶端',
    'notify_pending_outro' => '如果您不認得此用戶端，請在管理主控台中拒絕它。',

    // Email notification fired to other superusers when a peer has
    // just approved or rejected a pending client.
    'notify_action_approved_subject' => '有 OAuth 用戶端已核准',
    'notify_action_rejected_subject' => '有 OAuth 用戶端已拒絕',
    'notify_action_greeting' => '您好，',
    'notify_action_approved_intro' => ':actor 已核准一個待處理的 OAuth 用戶端。',
    'notify_action_rejected_intro' => ':actor 已拒絕一個待處理的 OAuth 用戶端。',
    'notify_action_client_name' => '用戶端名稱：',
    'notify_action_redirect' => '重新導向 URI：',
    'notify_action_reason' => '原因：',
    'notify_action_action' => '檢視 OAuth 用戶端',
];
