<?php

return [
    'nav_label' => 'MCP',
    'approved_oauth_clients' => 'Схвалені клієнти OAuth',
    'pending_oauth_clients' => 'OAuth-клієнти, що очікують схвалення',
    'show_revoked_toggle_show' => 'Показати відкликані',
    'show_revoked_toggle_hide' => 'Приховати відкликані',

    // Settings page.
    'settings_title' => 'Протокол контексту моделей (MCP)',
    'settings_intro' => 'OAuth-клієнти, які самостійно реєструються за допомогою динамічної реєстрації клієнтів (DCR), відображатимуться в черзі очікування, якщо їхня URL-адреса переспрямування не є адресою зворотного зв’язку (<code>localhost</code>, <code>127.0.0.1</code>) або довіреною схемою URI. Клієнти в черзі очікування не зможуть завершити процес OAuth, доки ви їх не схвалите. Створені адміністратором клієнти та автоматично схвалені реєстрації відразу потрапляють на вкладку «Схвалені».',

    'trusted_schemes_label' => 'Довірені користувацькі схеми URI',
    'trusted_schemes_help' => 'Використовуйте цей параметр, лише якщо у вас є мобільний або настільний застосунок, який виконує авторизацію через OAuth із власною схемою URI та навмисно запитує токени без областей доступу. Указуйте по одній схемі в кожному рядку (наприклад: <code>com.example.myapp</code>). Рядки, що починаються із символу #, вважаються коментарями.',
    'trusted_domains_label' => 'Довірені префікси доменів переспрямування',
    'trusted_domains_help' => 'Використовуйте цей параметр, лише якщо ви використовуєте власний клієнт OAuth (наприклад, внутрішній вебзастосунок компанії), який виконує авторизацію через OAuth зі зворотним викликом HTTP(S) і навмисно запитує токени без областей доступу. Указуйте по одному префіксу HTTP(S) у кожному рядку (наприклад: <code>https://client.example.com</code>). Якщо ви просто хочете пропустити чергу очікування схвалення для Claude або ChatGPT, скористайтеся параметром <strong>Автоматично схвалені хости постачальників MCP</strong> нижче. Рядки, що починаються із символу #, вважаються коментарями.',
    'auto_approve_hosts_label' => 'Автоматично схвалені хости постачальників MCP',
    'auto_approve_hosts_help' => 'Використовуйте цей параметр для сторонніх постачальників MCP (наприклад, Claude або ChatGPT), які мають пропускати чергу очікування схвалення. Указуйте по одному префіксу HTTP(S) у кожному рядку (наприклад: <code>https://claude.ai</code>). Для виконання будь-яких дій токенам, виданим клієнтам із цих хостів, усе одно потрібні стандартні області доступу <code>mcp:*</code>. Рядки, що починаються із символу #, вважаються коментарями.',
    'trusted_lists_saved' => 'Довірені списки збережено.',
    'trusted_list_not_string' => 'Цей список потрібно надіслати як текст.',
    'trusted_list_entry_invalid' => 'Рядок :line («:value») неприпустимий: :reason',
    'trusted_list_scheme_invalid' => 'Схема URI має починатися з літери й містити лише латинські літери ASCII, цифри та символи «+», «-» або «.» (наприклад, com.example.myapp). Не додавайте «://» і шлях.',
    'trusted_list_url_unparseable' => 'Запис не є коректною URL-адресою.',
    'trusted_list_url_scheme_required' => 'Запис має використовувати http:// або https:// (інші схеми потрібно вказувати в розділі «Довірені користувацькі схеми URI»).',
    'trusted_list_url_host_required' => 'Запис має містити хост (наприклад, https://client.example.com).',
    'trusted_list_url_no_query_or_fragment' => 'Запис не повинен містити рядок запиту або фрагмент.',

    // Pending queue.
    'pending_header' => 'OAuth-клієнти, що очікують схвалення',
    'pending_empty' => 'Жоден OAuth-клієнт не очікує схвалення.',
    'pending_col_name' => 'Назва клієнта',
    'pending_col_redirect' => 'URI переспрямування',
    'pending_col_registered_ip' => 'IP-адреса реєстрації',
    'pending_col_registered_at' => 'Зареєстровано',
    'pending_col_actions' => 'Дії',
    'pending_action_approve' => 'Схвалити',
    'pending_action_reject' => 'Відхилити',
    'pending_action_reject_reason_placeholder' => 'Необов’язкова причина відхилення',

    'approved_success' => 'OAuth-клієнта схвалено.',
    'rejected_success' => 'OAuth-клієнта відхилено.',
    'action_requires_superuser' => 'Лише суперадміністратори можуть схвалювати або відхиляти OAuth-клієнтів.',
    'client_not_found' => 'Не вдалося знайти цей клієнт OAuth.',

    // Reject modal.
    'reject_modal_title' => 'Відхилити OAuth-клієнта',
    'reject_modal_intro' => 'Відхилення клієнта заблокує для нього можливість завершувати будь-які майбутні процеси OAuth. Якщо клієнта зареєстрував законний користувач, зазначте причину відхилення, щоб користувач знав, чому його відхилено.',
    'reject_modal_reason_label' => 'Причина (необов’язково)',

    // End-user-facing messages when a pending/rejected client's
    // authorize link is opened or token exchange is attempted.
    'client_not_approved_title' => 'OAuth-клієнта не схвалено',
    'client_not_approved_name' => 'Назва клієнта:',
    'client_not_approved_redirect' => 'URI переспрямування:',
    'client_pending_message' => 'Цей OAuth-клієнт очікує схвалення адміністратора. Якщо ви очікували, що цей застосунок буде схвалено, зверніться до адміністратора Snipe-IT.',
    'client_rejected_message' => 'Цього OAuth-клієнта відхилено адміністратором, тому його більше не можна використовувати.',

    // MCP consent screen callout + REST API rejection message.
    'consent_redirect_warning' => 'Після авторизації вас буде переспрямовано на цю адресу. Якщо ви не впізнаєте цю адресу, НЕ продовжуйте.',
    'rest_api_rejects_mcp_only_token' => 'Цей OAuth-токен призначено лише для використання з MCP, і його не можна використовувати для доступу до REST API.',

    // AlertMenu entry.
    'alert_menu_pending_count_one' => ':count OAuth-клієнт очікує на ваше схвалення',
    'alert_menu_pending_count_many' => ':count OAuth-клієнтів очікують на ваше схвалення',

    'dashboard_tile_label' => 'OAuth-клієнти, що очікують схвалення',

    // Email notification fired to active superusers when a new DCR-
    // registered client lands in the pending queue.
    'notify_pending_subject' => 'Новий OAuth-клієнт очікує на ваше схвалення',
    'notify_pending_greeting' => 'Привіт,',
    'notify_pending_intro' => 'Новий OAuth-клієнт самостійно зареєструвався й очікує на ваш розгляд, перш ніж зможе завершити процес OAuth.',
    'notify_pending_client_name' => 'Назва клієнта:',
    'notify_pending_redirect' => 'URI переспрямування:',
    'notify_pending_ip' => 'Зареєстровано з IP-адреси:',
    'notify_pending_action' => 'Переглянути клієнтів, які очікують схвалення',
    'notify_pending_outro' => 'Якщо ви не впізнаєте цього клієнта, відхиліть його в консолі адміністратора.',

    // Email notification fired to other superusers when a peer has
    // just approved or rejected a pending client.
    'notify_action_approved_subject' => 'OAuth-клієнта схвалено',
    'notify_action_rejected_subject' => 'OAuth-клієнта відхилено',
    'notify_action_greeting' => 'Привіт,',
    'notify_action_approved_intro' => ':actor схвалив OAuth-клієнта, який очікував схвалення.',
    'notify_action_rejected_intro' => ':actor відхилив OAuth-клієнта, який очікував схвалення.',
    'notify_action_client_name' => 'Назва клієнта:',
    'notify_action_redirect' => 'URI переспрямування:',
    'notify_action_reason' => 'Причина:',
    'notify_action_action' => 'Переглянути OAuth-клієнтів',
];
