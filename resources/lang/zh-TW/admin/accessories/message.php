<?php

return [

    'does_not_exist' => '配件 [:id] 不存在',
    'not_found' => '沒有找到該配件',
    'assoc_users' => '使用者目前已借出 :count 組配件。請在繳回配件後重試。 ',

    'create' => [
        'error' => '新增配件失敗，請重試。',
        'success' => '新增配件成功。',
    ],

    'update' => [
        'error' => '更新配件失敗，請重試。',
        'success' => '更新配件成功。',
    ],

    'delete' => [
        'confirm' => '您確定要刪除此配件嗎？',
        'error' => '刪除配件時發生問題。請再試一次。',
        'success' => '刪除配件成功。',
        'bulk_success' => '配件已成功刪除。|:count 個配件已成功刪除。',
        'partial_success' => ':count 個配件已成功刪除，但其他配件無法刪除。詳情請見下方。|:count 個配件已成功刪除，但其他配件無法刪除。詳情請見下方。',
    ],

    'checkout' => [
        'error' => '配件借出失敗。請再試一次。',
        'success' => '借出配件成功。',
        'unavailable' => '配件不足無法借出, 檢查可用數量.',
        'user_does_not_exist' => '使用者不正確。請再試一次。',
        'checkout_qty' => [
            'lte' => '目前此類型只有一個可用的配件，您正在試圖借出 :checkout_qty 個。 請修改借出數量或是該配件的庫存量後再試一次。|有 :number_currently_remaining 個可用配件，您正在試圖借出 :checkout_qty 個。請修改借出數量或是該配件的庫存量後再試一次。',
        ],

    ],

    'checkin' => [
        'error' => '配件繳回失敗。請再試一次。',
        'success' => '繳回配件成功。',
        'user_does_not_exist' => '使用者不正確。請再試一次。',
    ],

    'restore' => [
        'error' => '配件未還原，請再試一次',
        'success' => '配件已成功還原。',
    ],

    'bulk' => [
        'no_accessories_selected' => '未選取任何配件。',
        'no_action_selected' => '請從下拉選單中選擇一個動作。',
        'no_fields_updated' => '沒有欄位被更改，因此沒有更新任何內容。',
        'skipped_unauthorized' => '已略過 :count 個配件，因為您沒有更新它們的權限。',

        'update' => [
            'success' => '已更新 :count 個配件。|已更新 :count 個配件。',
            'none_updated' => '所選配件無法更新。詳情請見下方錯誤訊息。|所選配件皆無法更新。詳情請見下方錯誤訊息。',
        ],

        'restore' => [
            'success' => '已還原 :count 個配件。|已還原 :count 個配件。',
        ],

        'checkin_selected' => [
            'no_rows_selected' => '未選取任何已借出的配件。',
            'success' => '已繳回 :count 筆配件借出。|已繳回 :count 筆配件借出。',
        ],

        'checkout' => [
            'nothing_selectable' => '所選配件皆無法借出。已封存的配件及無剩餘庫存的配件已被排除。',
            'excluded_notice' => '以下配件已從本次借出中排除，因為它們已封存或無剩餘庫存：',
            'skipped_archived' => '已略過 :name，因為它已封存。',
            'skipped_unavailable' => '已略過 :name，因為目前沒有可用的單位。',
            'skipped_company_mismatch' => '已略過 :name，因為它屬於與所選目標不同的公司（:item_company）。',
            'summary' => '已借出 :total 個配件中的 :checked_out 個。',
        ],
    ],
];
