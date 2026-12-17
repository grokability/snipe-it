<?php

return [
    'nav_label' => 'MCP',
    'approved_oauth_clients' => 'کلاینت‌های OAuth تأییدشده',
    'pending_oauth_clients' => 'کلاینت‌های OAuth در انتظار تأیید',
    'show_revoked_toggle_show' => 'نمایش باطل‌شده‌ها',
    'show_revoked_toggle_hide' => 'پنهان‌سازی باطل‌شده‌ها',

    // Settings page.
    'settings_title' => 'پروتکل زمینه مدل (MCP)',
    'settings_intro' => 'OAuth clients that self-register via Dynamic Client Registration (DCR) will be visible in the pending queue if their redirect URL is not a loopback address (<code>localhost</code>, <code>127.0.0.1</code>) or a trusted URI scheme. Pending clients cannot complete an OAuth flow until you approve them. Admin-created clients and auto-approved registrations go straight to the Approved tab.',

    'trusted_schemes_label' => 'طرح‌واره‌های سفارشی URI مورد اعتماد',
    'trusted_schemes_help' => 'Use this only if you have a mobile or desktop app that does OAuth with a custom URI scheme and intentionally requests tokens with no scopes. One scheme per line (for example: <code>com.example.myapp</code>). Lines starting with # are treated as comments.',
    'trusted_domains_label' => 'پیشوندهای دامنه بازگشت مورد اعتماد',
    'trusted_domains_help' => 'Use this only if you run a first-party OAuth client (for example, an internal company web app) that does OAuth with an http(s) callback and intentionally requests tokens with no scopes. One http(s) prefix per line (for example: <code>https://client.example.com</code>). If you just want to skip the pending-approval queue for Claude or ChatGPT, use <strong>Auto-approved MCP Provider Hosts</strong> below. Lines starting with # are treated as comments.',
    'auto_approve_hosts_label' => 'Auto-approved MCP Provider Hosts',
    'auto_approve_hosts_help' => 'Use this for third-party MCP providers (like Claude or ChatGPT) that should skip the pending-approval queue. One http(s) prefix per line (for example: <code>https://claude.ai</code>). Tokens issued to clients from these hosts still require the normal <code>mcp:*</code> scopes to do anything. Lines starting with # are treated as comments.',
    'trusted_lists_saved' => 'فهرست‌های مورد اعتماد ذخیره شدند.',
    'trusted_list_not_string' => 'This list must be submitted as text.',
    'trusted_list_entry_invalid' => 'Line :line (":value") is not valid: :reason',
    'trusted_list_scheme_invalid' => 'URI scheme must be ASCII letters, digits, "+", "-", or "." starting with a letter (e.g. com.example.myapp). Leave off "://" and any path.',
    'trusted_list_url_unparseable' => 'Entry is not a parseable URL.',
    'trusted_list_url_scheme_required' => 'Entry must use http:// or https:// (other schemes belong in Trusted Custom URI Schemes).',
    'trusted_list_url_host_required' => 'Entry must include a host (e.g. https://client.example.com).',
    'trusted_list_url_no_query_or_fragment' => 'Entry must not include a query string or fragment.',

    // Pending queue.
    'pending_header' => 'کلاینت‌های OAuth در انتظار تأیید',
    'pending_empty' => 'هیچ کلاینت OAuth در انتظار تأیید نیست.',
    'pending_col_name' => 'نام کلاینت',
    'pending_col_redirect' => 'URI بازگشت',
    'pending_col_registered_ip' => 'IP ثبت‌شده',
    'pending_col_registered_at' => 'تاریخ ثبت',
    'pending_col_actions' => 'اقدامات',
    'pending_action_approve' => 'تأیید',
    'pending_action_reject' => 'رد کردن',
    'pending_action_reject_reason_placeholder' => 'دلیل اختیاری برای رد کردن',

    'approved_success' => 'کلاینت OAuth تأیید شد.',
    'rejected_success' => 'کلاینت OAuth رد شد.',
    'action_requires_superuser' => 'فقط کاربران ارشد (Superusers) می‌توانند کلاینت‌های OAuth را تأیید یا رد کنند.',
    'client_not_found' => 'آن کلاینت OAuth یافت نشد.',

    // Reject modal.
    'reject_modal_title' => 'رد کلاینت OAuth',
    'reject_modal_intro' => 'رد کلاینت از تکمیل هرگونه فرایند OAuth در آینده توسط آن جلوگیری می‌کند. اگر کلاینت توسط شخص معتبری ثبت شده است، دلیل رد کردن را قید کنید تا از علت آن مطلع شود.',
    'reject_modal_reason_label' => 'دلیل (اختیاری)',

    // End-user-facing messages when a pending/rejected client's
    // authorize link is opened or token exchange is attempted.
    'client_not_approved_title' => 'کلاینت OAuth تأیید نشده است',
    'client_not_approved_name' => 'نام کلاینت:',
    'client_not_approved_redirect' => 'URI بازگشت:',
    'client_pending_message' => 'این کلاینت OAuth در انتظار تأیید مدیر سیستم است. در صورتی که انتظار داشتید این برنامه تأیید شده باشد، با مدیر اسنایپ‌آی‌تی خود تماس بگیرید.',
    'client_rejected_message' => 'این کلاینت OAuth توسط مدیر رد شده است و دیگر قابل استفاده نیست.',

    // MCP consent screen callout + REST API rejection message.
    'consent_redirect_warning' => 'پس از تأیید، شما به این نشانی هدایت خواهید شد. اگر آن را نمی‌شناسید، ادامه ندهید.',
    'rest_api_rejects_mcp_only_token' => 'این توکن OAuth فقط برای استفاده در MCP محدود شده است و نمی‌تواند برای REST API استفاده شود.',

    // AlertMenu entry.
    'alert_menu_pending_count_one' => ':count کلاینت OAuth در انتظار تأیید شماست',
    'alert_menu_pending_count_many' => ':count کلاینت OAuth در انتظار تأیید شما هستند',

    'dashboard_tile_label' => 'کلاینت‌های OAuth در انتظار تأیید',

    // Email notification fired to active superusers when a new DCR-
    // registered client lands in the pending queue.
    'notify_pending_subject' => 'یک کلاینت OAuth جدید در انتظار تأیید شما است',
    'notify_pending_greeting' => 'سلام،',
    'notify_pending_intro' => 'یک کلاینت OAuth جدید به‌صورت خودکار ثبت‌نام کرده است و برای تکمیل فرایند OAuth در انتظار بررسی شماست.',
    'notify_pending_client_name' => 'نام کلاینت:',
    'notify_pending_redirect' => 'URI بازگشت:',
    'notify_pending_ip' => 'ثبت‌شده از IP:',
    'notify_pending_action' => 'بررسی کلاینت‌های در انتظار',
    'notify_pending_outro' => 'اگر این کلاینت را نمی‌شناسید، آن را در کنسول مدیریت رد کنید.',

    // Email notification fired to other superusers when a peer has
    // just approved or rejected a pending client.
    'notify_action_approved_subject' => 'یک کلاینت OAuth تأیید شد',
    'notify_action_rejected_subject' => 'یک کلاینت OAuth رد شد',
    'notify_action_greeting' => 'سلام،',
    'notify_action_approved_intro' => ':actor یک کلاینت OAuth در انتظار را تأیید کرد.',
    'notify_action_rejected_intro' => ':actor یک کلاینت OAuth در انتظار را رد کرد.',
    'notify_action_client_name' => 'نام کلاینت:',
    'notify_action_redirect' => 'URI بازگشت:',
    'notify_action_reason' => 'دلیل:',
    'notify_action_action' => 'بررسی کلاینت‌های OAuth',
];
