<?php

return [

    'invalid_category_type' => '此類別必須是耗材類別。',
    'does_not_exist' => '耗材不存在。',

    'create' => [
        'error' => '新增耗材失敗，請重試。',
        'success' => '新增耗材成功。',
    ],

    'update' => [
        'error' => '更新耗材失敗，請重試。',
        'success' => '更新耗材成功。',
    ],

    'delete' => [
        'confirm' => '您確定要刪除此耗材嗎？',
        'error' => '刪除耗材時發生問題。請再試一次。',
        'success' => '刪除耗材成功。',
        'bulk_success' => '耗材已成功刪除。|:count 個耗材已成功刪除。',
        'partial_success' => ':count 個耗材已成功刪除，但其他耗材無法刪除。詳情請見下方。|:count 個耗材已成功刪除，但其他耗材無法刪除。詳情請見下方。',
    ],

    'checkout' => [
        'error' => '耗材領取失敗，請重試。',
        'success' => '耗材領取成功。',
        'user_does_not_exist' => '使用者不正確。請再試一次。',
        'unavailable' => '借出的耗材不足。請檢查剩餘數量。',
    ],

    'consumed' => [
        'success' => '配發已標記為已消耗。',
        'bulk_success' => ':count 筆配發已標記為已消耗。|:count 筆配發已標記為已消耗。',
        'already' => '該配發已標記為已消耗。',
        'error' => '無法將配發標記為已消耗，請再試一次。',
        'no_rows_selected' => '未選取任何有效的配發。',
    ],

    'checkin' => [
        'error' => '耗材登記失敗，請重試。',
        'success' => '耗材登記成功',
        'user_does_not_exist' => '使用者不正確。請再試一次。',
    ],

    'restore' => [
        'error' => '耗材未還原，請再試一次',
        'success' => '耗材已成功還原。',
    ],

    'bulk' => [
        'no_consumables_selected' => '未選取任何耗材。',
        'no_action_selected' => '請從下拉選單中選擇一個動作。',
        'no_fields_updated' => '沒有欄位被更改，因此沒有更新任何內容。',
        'skipped_unauthorized' => '已略過 :count 個耗材，因為您沒有更新它們的權限。',
        'consumed_appended' => ':count 筆未處理配發已標記為已消耗。|:count 筆未處理配發已標記為已消耗。',

        'update' => [
            'success' => '已更新 :count 個耗材。|已更新 :count 個耗材。',
            'none_updated' => '所選耗材無法更新。詳情請見下方錯誤訊息。|所選耗材皆無法更新。詳情請見下方錯誤訊息。',
        ],

        'restore' => [
            'success' => '已還原 :count 個耗材。|已還原 :count 個耗材。',
        ],
    ],
];
