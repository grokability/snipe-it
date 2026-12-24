<?php

return [
    'does_not_exist' => '公司不存在',
    'deleted' => '已刪除公司',
    'assoc_users' => '此公司目前與 Snipe-IT 中至少一個其他項目（位置、使用者、授權、資產等）相關聯，無法刪除。請更新您的型號，使其不再參照此公司，然後再試一次。 ',
    'create' => [
        'error' => '新增公司失敗，請重試。',
        'success' => '新增公司成功。',
    ],
    'update' => [
        'error' => '更新公司失敗，請重試。',
        'success' => '更新公司成功。',
    ],
    'delete' => [
        'confirm' => '您確定要刪除此公司嗎？',
        'error' => '刪除公司時發生問題。請再試一次。',
        'success' => '刪除公司成功。',
        'bulk_success' => '公司已成功刪除。|:count 家公司已成功刪除。',
        'partial_success' => '公司已成功刪除。詳情請見下方。 | :count 家公司已成功刪除。詳情請見下方。',
    ],
    'webhook_fields_require_superuser' => 'Webhook 設定欄位（:fields）只能由超級使用者修改。',
];
