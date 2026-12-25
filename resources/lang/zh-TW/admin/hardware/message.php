<?php

return [

    'undeployable' => '以下資產無法部署，已從借出清單中移除：:asset_tags',
    'does_not_exist' => '資產不存在',
    'does_not_exist_var' => '找不到資產標籤為 :asset_tag 的資產。',
    'no_tag' => '未提供資產標籤。',
    'does_not_exist_or_not_requestable' => '該資產不存在或無法申請。',
    'assoc_users' => '此資產目前已借給某個使用者，不能被刪除，請檢查資產狀態，然後再嘗試刪除。',
    'warning_audit_date_mismatch' => '此資產的下次稽核日期（:next_audit_date）早於最後稽核日期（:last_audit_date）。請更新下次稽核日期。',
    'labels_generated' => '標籤已成功產生。',
    'error_generating_labels' => '產生標籤時發生錯誤。',
    'no_assets_selected' => '未選取任何資產。',

    'create' => [
        'error' => '新增資產失敗，請重試。',
        'success' => '新增資產成功。',
        'success_no_checkout' => '資產已成功建立，但未借出，因為您沒有借出資產的權限。',
        'checkout_skipped_no_permission' => '資產已建立，但未借出給所要求的目標，因為您沒有借出資產的權限。',
        'success_linked' => '資產標籤 :tag 已成功建立。<strong><a href=":link" style="color: white;">點擊這裡查看</a></strong>。',
        'multi_success_linked' => '資產標籤 :links 已成功建立。|:count 個資產已成功建立。:links。',
        'partial_failure' => '一個資產無法建立。原因：:failures|:count 個資產無法建立。原因：:failures',
        'target_not_found' => [
            'user' => '找不到指定的使用者。',
            'asset' => '找不到指定的資產。',
            'location' => '找不到指定的位置。',
        ],
    ],

    'update' => [
        'error' => '更新資產失敗，請重試。',
        'success' => '更新資產成功。',
        'encrypted_warning' => '資產更新成功，但由於權限不足，加密自訂欄位未被更新',
        'nothing_updated' => '沒有欄位被選擇，因此沒有更新任何內容。',
        'no_assets_selected' => '沒有資產被選取，因此沒有更新任何內容。',
        'assets_do_not_exist_or_are_invalid' => '選取的資產無法更新。',
    ],

    'bulk_update' => [
        'success' => '資產已成功更新。|:count 個資產已成功更新。',
        'partial' => '已成功更新 :success 個資產，:failed 個失敗。詳情請見結果陣列。',
        'error' => '沒有資產被更新。詳情請見結果陣列。',
    ],

    'restore' => [
        'error' => '恢復資產失敗，請重試。',
        'success' => '恢復資產成功。',
        'bulk_success' => '資產成功還原。',
        'nothing_updated' => '未選擇任何資產，因此未進行任何還原。',
    ],

    'audit' => [
        'error' => '資產稽核失敗：:error ',
        'success' => '資產稽核成功登錄。',
    ],

    'deletefile' => [
        'error' => '刪除檔案失敗，請重試。',
        'success' => '刪除檔案成功。',
    ],

    'upload' => [
        'error' => '上傳檔案失敗，請重試。',
        'success' => '上傳檔案成功。',
        'nofiles' => '您尚未選擇要上傳的檔案，或上傳的檔案太大。',
        'invalidfiles' => '一個或多個檔案太大或屬於不被允許的檔案類型。允許上傳的檔案類型：png, gif, jpg, doc, docx, pdf, txt。',
    ],

    'import' => [
        'import_button' => '執行匯入',
        'error' => '某些項目沒有被正確匯入。',
        'errorDetail' => '以下項目由於錯誤未被匯入。',
        'success' => '您的檔案已被匯入。',
        'file_delete_success' => '您的檔案已成功刪除。',
        'file_delete_error' => '您的檔案無法被刪除。',
        'file_missing' => '選取的檔案遺失',
        'file_already_deleted' => '選取的檔案已被刪除',
        'file_missing_on_disk' => '此匯入的檔案已不在磁碟上。它可能已在 Snipe-IT 之外被刪除。請刪除此項目並重新上傳檔案後再試一次。',
        'file_empty' => '此檔案沒有資料列。無法從中匯入任何內容。',
        'already_processing' => '此匯入目前正由另一位使用者處理。請等待其完成後再試一次。',
        'header_row_missing' => '此檔案沒有可辨識的標題列。請刪除此項目並重新上傳檔案後再試一次。',
        'header_row_has_malformed_characters' => '標頭列中的一個或多個屬性包含異常的 UTF-8 字元',
        'content_row_has_malformed_characters' => '內容的第一列中的一個或多個屬性包含異常的 UTF-8 字元',
        'transliterate_failure' => '由於輸入中包含無效字元，從 :encoding 轉換至 UTF-8 失敗',
        'bulk_delete' => [
            'button' => '刪除所選項目（:count）',
            'confirm_title' => '要刪除所選的匯入檔案嗎？',
            'confirm_body' => '您即將永久刪除 :count 個匯入檔案。此操作無法復原。',
            'confirm_button' => '刪除',
            'success' => '匯入檔案已成功刪除。|:count 個匯入檔案已成功刪除。',
            'skipped' => '已略過 :count 個檔案，因為您沒有刪除它們的權限。',
            'select_all' => '選取此頁面上的所有檔案',
            'select_row' => '選取 :file 以進行大量刪除',
        ],
        'row_count' => '{0} 此檔案中沒有資料列|{1} 有 :count 列資料可匯入|[2,*] 有 :count 列資料可匯入',
        'summary' => [
            'created' => '新增於',
            'updated' => '已更新',
            'skipped' => '已作為重複項目略過',
            'errored' => '發生錯誤',
            'no_changes' => '匯入已完成，但沒有建立或更新任何內容。每一列都被略過，通常是因為底層紀錄已存在。請檢查下方計數，如不符合預期，請調整 CSV 或匯入類型。',
        ],
        'type_required' => '請在繼續之前選取匯入類型。',
        'processing' => '正在處理您的匯入。請等待完成後再關閉頁面。',
        'backup_running' => '正在匯入前執行備份。檔案較大時可能需要一段時間。請稍候。',
        'backup_label' => '匯入前備份',
        'backup_complete' => '備份完成',
        'import_label' => '匯入',
        'required_fields_missing' => '以下必填欄位尚未對應：:fields',
        'history' => [
            'missing_asset_tag_identity' => '（缺少資產標籤）',
            'missing_asset_tag_message' => '已略過該列：未提供資產標籤。',
            'asset_not_found_message' => '具有此標籤的資產不存在。請先匯入資產，然後重新執行歷史紀錄匯入。',
            'target_not_matched_message' => '沒有 :target_type 與「:name」相符。對於使用者，請切換步驟 1 中的配對選項，或先建立該使用者。對於位置，請確保 CSV 中的位置名稱與現有位置完全相符。',
            'invalid_target_type_message' => '無法辨識目標類型「:value」。請使用「user」或「location」，或將該欄留空以預設為 user。',
        ],
        'wizard' => [
            'step_type' => '選擇類型',
            'step_map' => '對應欄位',
            'step_preview' => '預覽',
            'back' => '返回',
            'next' => '下一頁',
            'preview_button' => '預覽',
            'process' => '處理匯入',
            'preview_intro' => '正在預覽套用對應後的前 :count 列。如果您需要在匯入前編輯對應的屬性，請使用「返回」按鈕。',
        ],
    ],

    'delete' => [
        'confirm' => '您確定要刪除此資產嗎？',
        'error' => '刪除資產時發生問題，請重試。',
        'assigned_to_error' => '{1}資產標籤：:asset_tag 目前已被借出。請在刪除前先繳回此裝置。|[2,*]資產標籤：:asset_tag 目前已被借出。請在刪除前先繳回這些裝置。',
        'nothing_updated' => '沒有資產被選擇，因此沒有更新任何內容。',
        'success' => '刪除資產成功。',
    ],

    'checkout' => [
        'error' => '借出資產失敗，請重試。',
        'success' => '借出資產成功。',
        'user_does_not_exist' => '無效使用者，請重試。',
        'not_available' => '此資產無法借出',
        'no_assets_selected' => '你必須至少選擇一項資產。',
    ],

    'multi-checkout' => [
        'error' => '資產借出失敗，請重試。|資產借出失敗，請重試。',
        'success' => '資產借出成功。|資產借出成功。',
    ],

    'multi-checkin' => [
        'error' => '資產繳回失敗，請重試。|資產繳回失敗，請重試。',
        'success' => '資產繳回成功。|資產繳回成功。',
        'no_assets_selected' => '你必須至少選擇一項資產。',
    ],

    'multi-audit' => [
        'success' => ':count 個資產已成功盤點。|:count 個資產已成功盤點。',
        'partial_error' => '已稽核 :success 項資產，:failed 項失敗。請查看下方錯誤並再試一次。|已稽核 :success 項資產，:failed 項失敗。請查看下方錯誤並再試一次。',
        'no_assets_selected' => '你必須至少選擇一項資產。',
    ],

    'checkin' => [
        'error' => '繳回資產失敗，請重試。',
        'success' => '繳回資產成功。',
        'updated_without_checkin' => '此資產先前已繳回，但您在表單中設定的欄位（狀態、位置、名稱、備註）仍已套用。',
        'user_does_not_exist' => '無效使用者，請重試。',
        'already_checked_in' => '資產已繳回。',
        'force_checkin_orphaned_success' => '無效的分配已成功清除。',
        'force_checkin_not_orphaned' => '項目目前不在無效的分配狀態。',
        'force_checkin_error' => '無法清除無效的分配。',

    ],

    'requests' => [
        'error' => '申請失敗，請重試。',
        'success' => '申請已成功送出。',
        'canceled' => '申請已成功取消。',
        'cancel' => '取消這項物品的申請',
        'duplicate' => '您已有一筆此項目的有效申請。',
        'no_active' => '您沒有可取消的此項目有效申請。',
        'insufficient_stock' => '現有數量不足，無法滿足此申請。請先補充庫存。',
        'confirm_cancel_by_admin' => '要取消 :user 對 :item 的申請嗎？',
        'no_selection' => '未選取任何要處理的列。',
        'row_stale' => '申請 #:id 已非待處理狀態，已略過。',
        'row_qty_invalid' => '申請 #:id 的數量無效，已略過。',
        'row_user_missing' => '申請 #:id 沒有有效的目標使用者，已略過。',
        'row_asset_missing' => '申請 #:id 沒有有效的目標資產，已略過。',
        'row_asset_not_requesters' => '已略過申請 #:id：所選資產不屬於申請人。',
        'row_asset_not_available' => '已略過申請 #:id：所選資產並非此型號的可用單位。',
        'row_asset_taken' => '已略過申請 #:id：所選資產在送出前已指派給其他人。',
        'row_company_mismatch' => '已略過申請 #:id：:user 無法接收此公司的項目。',
        'row_over_allocated' => '已略過申請 #:id：送出時現有數量不足。',
        'no_target_assets_for_user' => ':user 沒有可供安裝的資產。',
        'no_available_units' => '此型號沒有可供發放的可用單位。',
        'bulk_summary' => '已處理 :total 筆申請中的 :fulfilled 筆。',
        'bulk_fulfill_notification_intro' => '處理時，以下內容將套用到每一筆已勾選的申請：',
    ],

];
