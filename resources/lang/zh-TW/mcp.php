<?php

return [

    // -----------------------------------------------------------------
    // Generic errors
    // -----------------------------------------------------------------
    'not_authenticated' => '未通過驗證',
    'unauthorized' => '未獲授權',
    'scope_denied' => '此權杖不具備此操作所需的 :scope 範圍',
    'scope_handshake_required' => '此權杖不帶有任何 MCP 範圍。呼叫 MCP 工具前，請重新授權連接器並授予至少一個 mcp:* 範圍。',
    'scope_session_description' => '開啟 MCP 工作階段並探索可用工具。這並不授予呼叫任何工具的權限。呼叫工具需要具備能力範圍（讀取、寫入等）。',
    'scope_read_description' => '檢視資產、使用者、授權及其他庫存資料',
    'scope_write_description' => '建立或編輯庫存項目及其屬性',
    'scope_delete_description' => '軟刪除項目並還原已刪除的項目',
    'scope_checkout_description' => '將資產、配件、組件、耗材與授權借出給使用者、位置或資產',
    'scope_checkin_description' => '繳回資產、配件、組件與授權',
    'scope_superadmin_description' => '管理權限群組。建立／更新／刪除群組及檢視群組清單時需要此權限',
    'id_or_name_required' => 'id 或名稱為必填',
    'id_username_or_email_required' => '請提供 id、使用者名稱或電子郵件',
    'provide_user_or_asset' => '請提供 assigned_to（使用者 ID）或 asset_id',

    // -----------------------------------------------------------------
    // "Not found" errors
    // -----------------------------------------------------------------
    'object_not_found' => '找不到指定的 :type',
    'asset_not_found' => '找不到資產',
    'user_not_found' => '找不到使用者',
    'accessory_not_found' => '找不到配件',
    'accessory_checkout_not_found' => '找不到配件借出記錄',
    'component_not_found' => '找不到組件',
    'component_checkout_not_found' => '找不到組件借出記錄',
    'consumable_not_found' => '找不到耗材',
    'license_not_found' => '找不到授權',
    'license_seat_not_found' => '找不到授權席位',
    'department_not_found' => '找不到部門',
    'company_not_found' => '找不到公司',
    'category_not_found' => '找不到類別',
    'manufacturer_not_found' => '找不到製造商',
    'supplier_not_found' => '找不到供應商',
    'status_label_not_found' => '找不到狀態標籤',
    'location_not_found' => '找不到位置',
    'asset_model_not_found' => '找不到資產型號',
    'depreciation_not_found' => '找不到折舊',
    'group_not_found' => '找不到群組',
    'checkout_target_not_found' => '找不到指定的 :type',

    // -----------------------------------------------------------------
    // Business rule errors
    // -----------------------------------------------------------------
    'asset_not_available' => '資產 :asset_tag 無法借出',
    'asset_not_checked_out' => '資產 :asset_tag 目前未借出',
    'asset_not_deleted' => '資產未刪除',
    'user_not_deleted' => '使用者未刪除',
    'user_cannot_delete_self' => '您無法刪除自己的帳戶',
    'user_has_items' => '使用者有獲指派的項目，無法刪除。請先繳回所有項目。',
    'cannot_edit_auth_fields' => '您沒有權限編輯此使用者的驗證欄位（使用者名稱、電子郵件、密碼、已啟用）',
    'username_taken' => '使用者名稱 :username 已被使用。請選擇其他使用者名稱。',
    'password_reset_sent' => '密碼重設連結已傳送至 :email',
    'password_reset_user_inactive' => '使用者 :username 未啟用，無法接收密碼重設電子郵件',
    'password_reset_no_email' => '使用者 :username 沒有留存電子郵件地址',
    'password_reset_ldap_user' => '使用者 :username 由 LDAP 管理，無法使用密碼重設',
    'password_reset_send_failed' => '傳送密碼重設電子郵件失敗：:error',
    'invalid_permissions_format' => '權限必須是有效的 JSON 物件',
    'invalid_permission_key' => '無效的權限鍵：:key',
    'invalid_permission_value' => ':key 的權限值必須為 1（授予）或 -1（拒絕）',
    'superadmin_required_for_groups' => '只有超級管理員可以指派權限群組',
    'no_available_seats' => '此授權沒有可用席位',
    'no_free_seat' => '找不到此授權的空閒席位',
    'seat_not_checked_out' => '此席位目前未借出',
    'no_units_available' => '此配件沒有可借出的單位',
    'no_units_remaining' => '沒有剩餘單位',
    'accessory_has_checkouts' => '配件有單位已借出，無法刪除。請先將其繳回。',
    'component_has_checkouts' => '組件有單位已借出，無法刪除。請先將其繳回。',
    'consumable_has_checkouts' => '耗材有項目已借出，無法刪除',
    'license_has_seats_assigned' => '授權有席位目前已指派，無法刪除。請先繳回所有席位。',
    'department_has_users' => '部門有使用者獲指派，無法刪除。請先重新指派所有使用者。',
    'location_has_child_locations' => '位置有子位置，無法刪除',
    'location_has_users' => '位置有使用者獲指派，無法刪除',
    'status_label_has_assets' => '狀態標籤有資產獲指派，無法刪除',
    'model_has_assets' => '型號有資產，無法刪除',
    'bulk_confirm_count_required' => '依篩選條件刪除時，confirm_count 為必填。請先以 dry_run=true 預覽批次，再以確切的 total_matched 值作為 confirm_count 重新呼叫。',
    'bulk_confirm_count_mismatch' => 'confirm_count :expected 與實際列數 :actual 不符。篩選結果可能自預覽後已變更。請以 dry_run=true 重新執行後再試一次。',
    'bulk_batch_has_undeletable' => '批次包含 :count 列無法刪除的資料（已借出、有子項目等）。傳入 skip_undeletable=true 以略過這些資料並刪除其餘資料，或移除阻礙因素後重試。',
    'bulk_dry_run_summary' => '預覽：符合 :total 列，提交時將刪除 :deletable 列。未做任何變更。',
    'bulk_delete_completed' => '大量刪除完成。已移除 :count 列。',
    'bulk_delete_failed' => '大量刪除失敗並已復原。原因：:failures',

    // -----------------------------------------------------------------
    // Operation failures
    // -----------------------------------------------------------------
    'create_failed' => '建立失敗：:error',
    'update_failed' => '更新失敗：:error',
    'update_no_fields' => '未提供可更新的欄位',
    'delete_failed' => '刪除失敗',
    'delete_failed_error' => '刪除失敗：:error',
    'checkin_failed' => '繳回失敗',
    'checkin_failed_error' => '繳回失敗：:error',
    'checkout_failed' => '借出失敗',
    'audit_failed' => '盤點失敗：:error',
    'note_save_failed' => '儲存備註失敗',
    'adjust_quantity_unsupported_item_type' => 'item_type 必須為下列其中之一：:types',

    // -----------------------------------------------------------------
    // Asset messages
    // -----------------------------------------------------------------
    'asset_found' => '已找到資產 :asset_tag',
    'asset_created' => '資產 :asset_tag 已成功建立',
    'asset_updated' => '資產 :asset_tag 已成功更新',
    'asset_deleted' => '資產 :asset_tag 已成功刪除',
    'asset_restored' => '資產 :asset_tag 已成功還原',
    'asset_checked_out' => '資產 :asset_tag 已成功借出',
    'asset_checked_in' => '資產 :asset_tag 已成功繳回',
    'asset_audited' => '已記錄資產 :asset_tag 的盤點',
    'note_added_to_asset' => '已將備註新增至資產 :asset_tag',
    'note_added_successfully' => '備註已成功新增',

    // -----------------------------------------------------------------
    // User messages
    // -----------------------------------------------------------------
    'current_user' => '目前使用者：:username',
    'user_found' => '已找到使用者 :username',
    'user_created' => '使用者 :username 已成功建立',
    'user_updated' => '使用者 :username 已成功更新',
    'user_deleted' => '使用者 :username 已成功刪除',
    'user_restored' => '使用者 :username 已成功還原',
    'two_factor_reset' => '已重設 :username 的雙因素驗證',
    'user_assets_found' => '找到使用者 :username 的 :count 項資產',
    'user_permissions_found' => '使用者 :username 有 :count 項有效權限',
    'profile_updated' => '個人資料已成功更新',

    // -----------------------------------------------------------------
    // Accessory messages
    // -----------------------------------------------------------------
    'accessory_created' => '配件 :name 已成功建立',
    'accessory_updated' => '配件 :name 已成功更新',
    'accessory_deleted' => '配件 :name 已成功刪除',
    'accessory_checked_out' => '配件 :name 已成功借出',
    'accessory_checked_in' => '配件 :name 已成功繳回',

    // -----------------------------------------------------------------
    // Component messages
    // -----------------------------------------------------------------
    'component_created' => '組件 :name 已成功建立',
    'component_updated' => '組件 :name 已成功更新',
    'component_deleted' => '組件 :name 已成功刪除',
    'component_checked_out' => '組件 :name 已借出至資產 :asset_tag',
    'component_checked_in' => '組件 :name 已成功繳回',

    // -----------------------------------------------------------------
    // Consumable messages
    // -----------------------------------------------------------------
    'consumable_found' => '已找到耗材 :name',
    'consumable_created' => '耗材 :name 已成功建立',
    'consumable_updated' => '耗材 :name 已成功更新',
    'consumable_deleted' => '耗材 :name 已成功刪除',
    'consumable_checked_out' => '耗材 :name 已借出給 :username',
    'consumable_outstanding_consumed' => ':name 的 :count 筆未結分配已標記為已消耗。|:name 的 :count 筆未結分配已標記為已消耗。',
    'consumable_no_outstanding_to_consume' => '耗材 :name 沒有可標記為已消耗的未結分配。',

    // -----------------------------------------------------------------
    // License messages
    // -----------------------------------------------------------------
    'license_found' => '已找到授權 :name',
    'license_created' => '授權 :name 已成功建立',
    'license_updated' => '授權 :name 已成功更新',
    'license_deleted' => '授權 :name 已成功刪除',
    'license_seat_checked_out_user' => '授權席位已借出給使用者 :username',
    'license_seat_checked_out_asset' => '授權席位已借出給資產 :asset_tag',
    'license_seat_checked_in' => '授權席位 :id 已成功繳回',

    // -----------------------------------------------------------------
    // Department messages
    // -----------------------------------------------------------------
    'department_created' => '部門 :name 已成功建立',
    'department_updated' => '部門 :name 已成功更新',
    'department_deleted' => '部門 :name 已成功刪除',

    // -----------------------------------------------------------------
    // Company messages
    // -----------------------------------------------------------------
    'company_found' => '已找到公司 :name',
    'company_created' => '公司 :name 已成功建立',
    'company_updated' => '公司 :name 已成功更新',
    'company_deleted' => '公司 :name 已成功刪除',

    // -----------------------------------------------------------------
    // Category messages
    // -----------------------------------------------------------------
    'category_found' => '已找到分類 :name',
    'category_created' => '分類 :name 已成功建立',
    'category_updated' => '分類 :name 已成功更新',
    'category_deleted' => '分類 :name 已成功刪除',
    'category_delete_failed' => '無法刪除分類：:error',

    // -----------------------------------------------------------------
    // Manufacturer messages
    // -----------------------------------------------------------------
    'manufacturer_found' => '已找到製造商 :name',
    'manufacturer_created' => '製造商 :name 已成功建立',
    'manufacturer_updated' => '製造商 :name 已成功更新',
    'manufacturer_deleted' => '製造商 :name 已成功刪除',

    // -----------------------------------------------------------------
    // Supplier messages
    // -----------------------------------------------------------------
    'supplier_found' => '已找到供應商 :name',
    'supplier_created' => '供應商 :name 已成功建立',
    'supplier_updated' => '供應商 :name 已成功更新',
    'supplier_deleted' => '供應商 :name 已成功刪除',

    // -----------------------------------------------------------------
    // Status label messages
    // -----------------------------------------------------------------
    'status_label_found' => '已找到狀態標籤 :name',
    'status_label_created' => '狀態標籤 :name 已成功建立',
    'status_label_updated' => '狀態標籤 :name 已成功更新',
    'status_label_deleted' => '狀態標籤 :name 已成功刪除',

    // -----------------------------------------------------------------
    // Location messages
    // -----------------------------------------------------------------
    'location_found' => '已找到位置 :name',
    'location_created' => '位置 :name 已成功建立',
    'location_updated' => '位置 :name 已成功更新',
    'location_deleted' => '位置 :name 已成功刪除',

    // -----------------------------------------------------------------
    // Asset model messages
    // -----------------------------------------------------------------
    'asset_model_found' => '已找到資產型號 :name',
    'asset_model_created' => '資產型號 :name 已成功建立',
    'asset_model_updated' => '資產型號 :name 已成功更新',
    'asset_model_deleted' => '資產型號 :name 已成功刪除',

    // -----------------------------------------------------------------
    // Depreciation messages
    // -----------------------------------------------------------------
    'depreciation_found' => '已找到折舊 :name',
    'depreciation_created' => '折舊 :name 已成功建立',
    'depreciation_updated' => '折舊 :name 已成功更新',
    'depreciation_deleted' => '折舊 :name 已成功刪除',

    // -----------------------------------------------------------------
    // Group messages
    // -----------------------------------------------------------------
    'group_found' => '已找到群組 :name',
    'group_created' => '群組 :name 已成功建立',
    'group_updated' => '群組 :name 已成功更新',
    'group_deleted' => '群組 :name 已成功刪除',

    // -----------------------------------------------------------------
    // Maintenance messages
    // -----------------------------------------------------------------
    'maintenance_created' => '維護 :name 已成功建立',
    'maintenance_already_completed' => '維護 :name 已於 :completed_at 完成',

    // -----------------------------------------------------------------
    // List messages
    // -----------------------------------------------------------------
    'list_assets' => '找到 :total 項資產，傳回 :count 項',
    'list_users' => '找到 :total 位使用者，傳回 :count 位',
    'list_consumables' => '找到 :total 項耗材，傳回 :count 項',
    'list_licenses' => '找到 :total 項授權，傳回 :count 項',
    'list_companies' => '找到 :total 間公司，傳回 :count 間',
    'list_categories' => '找到 :total 個分類，傳回 :count 個',
    'list_manufacturers' => '找到 :total 家製造商，傳回 :count 家',
    'list_suppliers' => '找到 :total 家供應商，傳回 :count 家',
    'list_status_labels' => '找到 :total 個狀態標籤，傳回 :count 個',
    'list_locations' => '找到 :total 個位置，傳回 :count 個',
    'list_asset_models' => '找到 :total 個資產型號，傳回 :count 個',
    'list_depreciations' => '找到 :total 項折舊，傳回 :count 項',
    'list_groups' => '找到 :total 個群組，傳回 :count 個',
    'list_maintenances' => '找到 :total 項維護，傳回 :count 項',
    'list_activity' => '找到 :total 筆活動記錄，傳回 :count 筆',
    'list_accessories' => '找到 :total 項配件，傳回 :count 項',
    'list_maintenance_types' => '找到 :total 種維護類型，傳回 :count 種',
    'maintenance_type_created' => '維護類型 :name 已建立。',
    'find_similar_models_identifier_required' => '請提供 model_id 或 model_name，以識別來源 AssetModel。',
    'find_similar_models_summary' => '已為與 :source 相似的 :total 個候選項目評分，傳回前 :count 個。',

    // -----------------------------------------------------------------
    // Upload tools
    // -----------------------------------------------------------------
    'id_or_asset_tag_required' => '需要提供 id 或 asset_tag，以識別資產。',
    'upload_image_decode_failed' => '無法解碼所提供的 image_base64。請確認該字串為有效的 base64。',
    'upload_image_tempfile_failed' => '無法將上傳的圖片暫存至伺服器上的暫存檔案。',
    'upload_image_save_failed' => '無法附加圖片。原因：:error',
    'upload_image_success' => '圖片已附加至資產 :asset_tag。',
    'list_asset_notes' => '找到資產 :asset_tag 的 :total 則備註，傳回 :count 則',
    'list_uploads' => '找到 :type 的 :total 個已上傳檔案，傳回 :count 個',
    'list_history' => '找到 :type 的 :total 筆歷史記錄，傳回 :count 筆',

    // -----------------------------------------------------------------
    // Offboard user tool
    // -----------------------------------------------------------------
    'offboard_identifier_required' => '請提供 username，或 first_name 加上 last_name，以識別要辦理離職的使用者。',
    'offboard_ambiguous_user' => '有多位使用者符合所提供的名稱。請詢問管理員要辦理哪位使用者的離職，並以其 username 再次呼叫此工具。',
    'offboard_dry_run_message' => '僅供預覽。尚未進行任何變更。請以 dry_run=false 再次呼叫此工具以執行。',
    'offboard_dry_run_summary' => ':username 的離職預覽：將釋出 :assets 項資產、:accessories 項配件、:seats 個授權席位。',
    'offboard_completed_message' => ':username 的離職作業已完成。使用者帳戶已軟刪除。',
    'offboard_completed_summary' => '已辦理 :username 的離職：已釋出 :assets 項資產、:accessories 項配件、:seats 個授權席位，使用者已軟刪除。',
    'offboard_failed' => '離職作業失敗，已回復。原因：:failures',
    'offboard_cross_company_blocked' => '無法辦理 :username 的離職，因為該使用者屬於一間或多間您無權存取的公司。必須由超級使用者辦理此使用者的離職，以避免跨公司的指派變成孤立項目。',
    'fk_not_found' => '找不到符合 :field = ":value" 的記錄。請傳入正確的名稱，或使用 :field 的 _id 變體並提供數值 ID。',
    'fk_ambiguous' => '有多筆記錄符合 :field = ":value"。請改為傳入數值 :id_field 以區分。',

    // -----------------------------------------------------------------
    // Transfer user assets tool
    // -----------------------------------------------------------------
    'transfer_identifier_required' => '請提供 :side 使用者的 username，或 first_name 加上 last_name。',
    'transfer_user_not_found' => '沒有使用者符合為 :side 使用者提供的識別資訊。',
    'transfer_ambiguous_user' => '有多位使用者符合 :side 的識別資訊。請詢問管理員要使用哪位使用者，並以其 username 再次呼叫此工具。',
    'transfer_same_user' => '來源使用者與目標使用者必須不同。',
    'transfer_dry_run_message' => '僅供預覽。尚未進行任何變更。請以 dry_run=false 再次呼叫此工具以執行。',
    'transfer_dry_run_summary' => '從 :from 移轉至 :to 的預覽：將移轉 :assets 項資產、:accessories 項配件、:seats 個授權席位。',
    'transfer_completed_message' => '從 :from 移轉至 :to 已完成。',
    'transfer_completed_summary' => '已從 :from 移轉至 :to：已移轉 :assets 項資產、:accessories 項配件、:seats 個授權席位。',
    'transfer_non_reassignable_prompt' => ':count 個授權席位無法移轉，因為該授權標記為不可重新指派（:names）。是否改為將其繳回？一旦繳回，這些席位將持續無法使用，且無法再借出給其他任何人。請以 checkin_non_reassignable_seats=true 再次呼叫此工具以將其繳回，或以 =false 將其保留給來源使用者。',
    'transfer_checked_in_suffix' => ':count 個不可重新指派的授權席位已繳回。這些席位將持續無法使用：:names',
    'transfer_skipped_suffix' => ':count 個不可重新指派的授權席位已保留給來源使用者：:names',
    'transfer_failed' => '移轉失敗，已回復。原因：:failures',

];
