<?php

return [

    'does_not_exist' => '組件不存在',

    'create' => [
        'error' => '新增組件失敗，請重試。',
        'success' => '新增組件成功。',
    ],

    'update' => [
        'error' => '更新組件失敗，請重試。',
        'success' => '更新組件成功。',
    ],

    'restore' => [
        'error' => '組件未還原，請再試一次',
        'success' => '組件已成功還原。',
    ],

    'delete' => [
        'confirm' => '您確定要刪除此組件嗎？',
        'error' => '刪除組件時發生問題。請再試一次。',
        'success' => '刪除組件成功。',
        'error_qty' => '此類型的部分組件仍在借出中。請先繳回後再試一次。',
    ],

    'checkout' => [
        'error' => '組件借出失敗。請再試一次。',
        'success' => '借出組件成功。',
        'user_does_not_exist' => '使用者不正確。請再試一次。',
        'unavailable' => '組件剩餘不足：剩餘 :remaining ，申請 :requested',
    ],

    'bulk' => [
        'no_components_selected' => '未選取任何組件。',
        'no_action_selected' => '請從下拉選單中選擇一個動作。',
        'no_fields_updated' => '沒有欄位被更改，因此沒有更新任何內容。',
        'skipped_unauthorized' => '已略過 :count 個組件，因為您沒有更新它們的權限。',

        'update' => [
            'success' => '已更新 :count 個組件。|已更新 :count 個組件。',
            'none_updated' => '所選組件無法更新。詳情請見下方錯誤訊息。|所選組件皆無法更新。詳情請見下方錯誤訊息。',
        ],

        'delete' => [
            'success' => '已刪除 :count 個組件。|已刪除 :count 個組件。',
            'partial_success' => '已刪除 :count 個組件。其餘項目的錯誤詳情請見下方。|已刪除 :count 個組件。其餘項目的錯誤詳情請見下方。',
        ],

        'restore' => [
            'success' => '已還原 :count 個組件。|已還原 :count 個組件。',
        ],

        'checkin_selected' => [
            'no_rows_selected' => '未選取任何已借出的組件。',
            'success' => '已在 :count 筆借出中繳回 :unit_count 個單位。|已在 :count 筆借出中繳回 :unit_count 個單位。',
        ],
    ],

    'checkin' => [
        'error' => '組件繳回失敗。請再試一次。',
        'success' => '繳回組件成功。',
        'user_does_not_exist' => '使用者不正確。請再試一次。',
    ],

];
