<?php

return [

    // -----------------------------------------------------------------
    // Generic errors
    // -----------------------------------------------------------------
    'not_authenticated' => 'احراز هویت نشده است',
    'unauthorized' => 'غیرمجاز',
    'scope_denied' => 'این توکن دارای محدوده دسترسی (scope) لازم یعنی :scope برای این عملیات نیست',
    'scope_handshake_required' => 'این توکن فاقد هرگونه محدوده دسترسی (scope) MCP است. مجدداً به اتصال‌دهنده مجوز دهید و حداقل یک محدوده mcp:* را قبل از فراخوانی ابزارهای MCP اعطا کنید.',
    'scope_session_description' => 'ایجاد یک نشست MCP و شناسایی ابزارهای موجود. دسترسی برای فراخوانی هیچ ابزاری را اعطا نمی‌کند. برای فراخوانی ابزارها، محدوده‌های قابلیت (خواندن، نوشتن و غیره) الزامی است.',
    'scope_read_description' => 'مشاهده دارایی‌ها، کاربران، مجوزها و سایر داده‌های موجودی',
    'scope_write_description' => 'ایجاد یا ویرایش اقلام موجودی و ویژگی‌های آن‌ها',
    'scope_delete_description' => 'حذف نرم اقلام و بازیابی موارد حذف‌شده',
    'scope_checkout_description' => 'تخصیص دارایی‌ها، لوازم جانبی، قطعات، اقلام مصرفی و مجوزها به کاربران، مکان‌ها یا دارایی‌ها',
    'scope_checkin_description' => 'تحویل گرفتن دارایی‌ها، لوازم جانبی، قطعات و مجوزها',
    'scope_superadmin_description' => 'مدیریت گروه‌های دسترسی. برای ایجاد / به‌روزرسانی / حذف گروه و مشاهده فهرست گروه‌ها الزامی است',
    'id_or_name_required' => 'ارائه شناسه (id) یا نام الزامی است',
    'id_username_or_email_required' => 'یک شناسه (id)، نام کاربری یا ایمیل ارائه دهید',
    'provide_user_or_asset' => 'شناسه کاربر (assigned_to) یا شناسه دارایی (asset_id) را ارائه دهید',

    // -----------------------------------------------------------------
    // "Not found" errors
    // -----------------------------------------------------------------
    'object_not_found' => 'مورد مشخص شده :type یافت نشد',
    'asset_not_found' => 'دارایی یافت نشد',
    'user_not_found' => 'کاربر یافت نشد',
    'accessory_not_found' => 'لوازم جانبی یافت نشد',
    'accessory_checkout_not_found' => 'رکورد واگذاری لوازم جانبی یافت نشد',
    'component_not_found' => 'قطعه یافت نشد',
    'component_checkout_not_found' => 'رکورد واگذاری قطعه یافت نشد',
    'consumable_not_found' => 'قلم مصرفی یافت نشد',
    'license_not_found' => 'فایل یافت نشد',
    'license_seat_not_found' => 'جایگاه مجوز یافت نشد',
    'department_not_found' => 'دپارتمان یافت نشد',
    'company_not_found' => 'شرکت یافت نشد',
    'category_not_found' => 'دسته‌بندی یافت نشد',
    'manufacturer_not_found' => 'سازنده یافت نشد',
    'supplier_not_found' => 'تامین‌کننده یافت نشد',
    'status_label_not_found' => 'برچسب وضعیت یافت نشد',
    'location_not_found' => 'مکان یافت نشد',
    'asset_model_not_found' => 'مدل دارایی یافت نشد',
    'depreciation_not_found' => 'استهلاک یافت نشد',
    'group_not_found' => 'گروه یافت نشد',
    'checkout_target_not_found' => 'مورد مشخص شده :type یافت نشد',

    // -----------------------------------------------------------------
    // Business rule errors
    // -----------------------------------------------------------------
    'asset_not_available' => 'دارایی :asset_tag برای واگذاری در دسترس نیست',
    'asset_not_checked_out' => 'دارایی :asset_tag در حال حاضر واگذار نشده است',
    'asset_not_deleted' => 'دارایی حذف نشده است',
    'user_not_deleted' => 'کاربر حذف نشده است',
    'user_cannot_delete_self' => 'شما نمی‌توانید حساب کاربری خود را حذف کنید',
    'user_has_items' => 'کاربر دارای اقلام واگذار شده است و نمی‌تواند حذف شود. ابتدا تمام اقلام را تحویل بگیرید.',
    'cannot_edit_auth_fields' => 'شما اجازه ویرایش فیلدهای احراز هویت (نام کاربری، ایمیل، رمز عبور، فعال بودن) را برای این کاربر ندارید',
    'username_taken' => 'نام کاربری :username قبلاً گرفته شده است. نام کاربری دیگری انتخاب کنید.',
    'password_reset_sent' => 'پیوند بازنشانی رمز عبور به :email ارسال شد',
    'password_reset_user_inactive' => 'کاربر :username غیرفعال است و نمی‌تواند ایمیل بازنشانی رمز عبور دریافت کند',
    'password_reset_no_email' => 'کاربر :username هیچ آدرس ایمیلی در پرونده خود ندارد',
    'password_reset_ldap_user' => 'کاربر :username توسط LDAP مدیریت می‌شود و امکان استفاده از بازنشانی رمز عبور را ندارد',
    'password_reset_send_failed' => 'ارسال ایمیل بازنشانی رمز عبور ناموفق بود: :error',
    'invalid_permissions_format' => 'سطوح دسترسی باید یک شیء معتبر JSON باشند',
    'invalid_permission_key' => 'کلید دسترسی نامعتبر است: :key',
    'invalid_permission_value' => 'مقدار دسترسی برای :key باید ۱ (مجاز) یا ۱- (رد) باشد',
    'superadmin_required_for_groups' => 'فقط مدیران ارشد (Superadmin) می‌توانند گروه‌های دسترسی را اختصاص دهند',
    'no_available_seats' => 'هیچ جایگاه آزادی برای این مجوز وجود ندارد',
    'no_free_seat' => 'هیچ جایگاه خالی برای این مجوز یافت نشد',
    'seat_not_checked_out' => 'این جایگاه در حال حاضر واگذار نشده است',
    'no_units_available' => 'هیچ واحدی از این لوازم جانبی برای واگذاری در دسترس نیست',
    'no_units_remaining' => 'هیچ واحدی باقی نمانده است',
    'accessory_has_checkouts' => 'لوازم جانبی دارای واحدهای واگذار شده است و نمی‌تواند حذف شود. ابتدا آن‌ها را تحویل بگیرید.',
    'component_has_checkouts' => 'قطعه دارای واحدهای واگذار شده است و نمی‌تواند حذف شود. ابتدا آن‌ها را تحویل بگیرید.',
    'consumable_has_checkouts' => 'قلم مصرفی دارای موارد واگذار شده است و نمی‌تواند حذف شود',
    'license_has_seats_assigned' => 'مجوز دارای جایگاه‌های تخصیص‌یافته است و نمی‌تواند حذف شود. ابتدا تمام جایگاه‌ها را تحویل بگیرید.',
    'department_has_users' => 'دپارتمان دارای کاربران تخصیص‌یافته است و نمی‌تواند حذف شود. ابتدا تمام کاربران را مجدداً تخصیص دهید.',
    'location_has_child_locations' => 'مکان دارای مکان‌های زیرمجموعه است و نمی‌تواند حذف شود',
    'location_has_users' => 'مکان دارای کاربران تخصیص‌یافته است و نمی‌تواند حذف شود',
    'status_label_has_assets' => 'برچسب وضعیت دارای دارایی‌های تخصیص‌یافته است و نمی‌تواند حذف شود',
    'model_has_assets' => 'مدل دارای دارایی است و نمی‌تواند حذف شود',
    'bulk_confirm_count_required' => 'پارامتر confirm_count هنگام حذف با فیلتر الزامی است. ابتدا پیش‌نمایش دسته را با dry_run=true بررسی کنید، سپس مجدداً با مقدار دقیق total_matched به عنوان confirm_count فراخوانی نمایید.',
    'bulk_confirm_count_mismatch' => 'مقدار confirm_count یعنی :expected با تعداد ردیف‌های واقعی یعنی :actual مطابقت ندارد. نتیجه فیلتر ممکن است از زمان پیش‌نمایش تغییر کرده باشد. با dry_run=true دوباره اجرا کرده و مجدداً تلاش کنید.',
    'bulk_batch_has_undeletable' => 'دسته شامل :count ردیف است که نمی‌توان آن‌ها را حذف کرد (واگذار شده، دارای فرزند و غیره). پارامتر skip_undeletable=true را برای نادیده گرفتن آن‌ها و حذف بقیه ارسال کنید، یا موانع را برطرف کرده و دوباره تلاش نمایید.',
    'bulk_dry_run_summary' => 'پیش‌نمایش: :total ردیف منطبق شد، :deletable مورد هنگام تایید حذف خواهد شد. هیچ تغییری اعمال نشد.',
    'bulk_delete_completed' => 'حذف گروهی کامل شد. :count ردیف حذف شد.',
    'bulk_delete_failed' => 'حذف گروهی ناموفق بود و تغییرات بازگردانده شد. علت: :failures',

    // -----------------------------------------------------------------
    // Operation failures
    // -----------------------------------------------------------------
    'create_failed' => 'ایجاد ناموفق بود: :error',
    'update_failed' => 'به‌روزرسانی ناموفق بود: :error',
    'update_no_fields' => 'هیچ فیلد قابل به‌روزرسانی ارائه نشده است',
    'delete_failed' => 'حذف ناموفق بود',
    'delete_failed_error' => 'حذف ناموفق بود: :error',
    'checkin_failed' => 'تحویل گرفتن ناموفق بود',
    'checkin_failed_error' => 'تحویل گرفتن ناموفق بود: :error',
    'checkout_failed' => 'واگذاری ناموفق بود',
    'audit_failed' => 'ممیزی ناموفق بود: :error',
    'note_save_failed' => 'ذخیره یادداشت ناموفق بود',
    'adjust_quantity_unsupported_item_type' => 'item_type must be one of: :types',

    // -----------------------------------------------------------------
    // Asset messages
    // -----------------------------------------------------------------
    'asset_found' => 'دارایی :asset_tag یافت شد',
    'asset_created' => 'دارایی :asset_tag با موفقیت ایجاد شد',
    'asset_updated' => 'دارایی :asset_tag با موفقیت به‌روزرسانی شد',
    'asset_deleted' => 'دارایی :asset_tag با موفقیت حذف شد',
    'asset_restored' => 'دارایی :asset_tag با موفقیت بازیابی شد',
    'asset_checked_out' => 'دارایی :asset_tag با موفقیت واگذار شد',
    'asset_checked_in' => 'دارایی :asset_tag با موفقیت تحویل گرفته شد',
    'asset_audited' => 'ممیزی برای دارایی :asset_tag ثبت شد',
    'note_added_to_asset' => 'یادداشت به دارایی :asset_tag افزوده شد',
    'note_added_successfully' => 'یادداشت با موفقیت اضافه شد',

    // -----------------------------------------------------------------
    // User messages
    // -----------------------------------------------------------------
    'current_user' => 'کاربر جاری: :username',
    'user_found' => 'کاربر :username یافت شد',
    'user_created' => 'کاربر :username با موفقیت ایجاد شد',
    'user_updated' => 'کاربر :username با موفقیت به‌روزرسانی شد',
    'user_deleted' => 'کاربر :username با موفقیت حذف شد',
    'user_restored' => 'کاربر :username با موفقیت بازیابی شد',
    'two_factor_reset' => 'احراز هویت دو مرحله‌ای برای :username بازنشانی شد',
    'user_assets_found' => 'تعداد :count دارایی برای کاربر :username یافت شد',
    'user_permissions_found' => 'کاربر :username دارای :count دسترسی موثر است',
    'profile_updated' => 'نمایه با موفقیت به‌روزرسانی شد',

    // -----------------------------------------------------------------
    // Accessory messages
    // -----------------------------------------------------------------
    'accessory_created' => 'لوازم جانبی :name با موفقیت ایجاد شد',
    'accessory_updated' => 'لوازم جانبی :name با موفقیت به‌روزرسانی شد',
    'accessory_deleted' => 'لوازم جانبی :name با موفقیت حذف شد',
    'accessory_checked_out' => 'لوازم جانبی :name با موفقیت واگذار شد',
    'accessory_checked_in' => 'لوازم جانبی :name با موفقیت تحویل گرفته شد',

    // -----------------------------------------------------------------
    // Component messages
    // -----------------------------------------------------------------
    'component_created' => 'قطعه :name با موفقیت ایجاد شد',
    'component_updated' => 'قطعه :name با موفقیت به‌روزرسانی شد',
    'component_deleted' => 'قطعه :name با موفقیت حذف شد',
    'component_checked_out' => 'قطعه :name به دارایی :asset_tag واگذار شد',
    'component_checked_in' => 'قطعه :name با موفقیت تحویل گرفته شد',

    // -----------------------------------------------------------------
    // Consumable messages
    // -----------------------------------------------------------------
    'consumable_found' => 'قلم مصرفی :name یافت شد',
    'consumable_created' => 'قلم مصرفی :name با موفقیت ایجاد شد',
    'consumable_updated' => 'قلم مصرفی :name با موفقیت به‌روزرسانی شد',
    'consumable_deleted' => 'قلم مصرفی :name با موفقیت حذف شد',
    'consumable_checked_out' => 'قلم مصرفی :name به :username واگذار شد',
    'consumable_outstanding_consumed' => ':count outstanding distribution of :name was marked consumed.|:count outstanding distributions of :name were marked consumed.',
    'consumable_no_outstanding_to_consume' => 'Consumable :name has no outstanding distributions to mark consumed.',

    // -----------------------------------------------------------------
    // License messages
    // -----------------------------------------------------------------
    'license_found' => 'مجوز :name یافت شد',
    'license_created' => 'مجوز :name با موفقیت ایجاد شد',
    'license_updated' => 'مجوز :name با موفقیت به‌روزرسانی شد',
    'license_deleted' => 'مجوز :name با موفقیت حذف شد',
    'license_seat_checked_out_user' => 'جایگاه مجوز به کاربر :username واگذار شد',
    'license_seat_checked_out_asset' => 'جایگاه مجوز به دارایی :asset_tag واگذار شد',
    'license_seat_checked_in' => 'جایگاه مجوز :id با موفقیت تحویل گرفته شد',

    // -----------------------------------------------------------------
    // Department messages
    // -----------------------------------------------------------------
    'department_created' => 'دپارتمان :name با موفقیت ایجاد شد',
    'department_updated' => 'دپارتمان :name با موفقیت به‌روزرسانی شد',
    'department_deleted' => 'دپارتمان :name با موفقیت حذف شد',

    // -----------------------------------------------------------------
    // Company messages
    // -----------------------------------------------------------------
    'company_found' => 'شرکت :name یافت شد',
    'company_created' => 'شرکت :name با موفقیت ایجاد شد',
    'company_updated' => 'شرکت :name با موفقیت به‌روزرسانی شد',
    'company_deleted' => 'شرکت :name با موفقیت حذف شد',

    // -----------------------------------------------------------------
    // Category messages
    // -----------------------------------------------------------------
    'category_found' => 'دسته‌بندی :name یافت شد',
    'category_created' => 'دسته‌بندی :name با موفقیت ایجاد شد',
    'category_updated' => 'دسته‌بندی :name با موفقیت به‌روزرسانی شد',
    'category_deleted' => 'دسته‌بندی :name با موفقیت حذف شد',
    'category_delete_failed' => 'دسته‌بندی نمی‌تواند حذف شود: :error',

    // -----------------------------------------------------------------
    // Manufacturer messages
    // -----------------------------------------------------------------
    'manufacturer_found' => 'سازنده :name یافت شد',
    'manufacturer_created' => 'سازنده :name با موفقیت ایجاد شد',
    'manufacturer_updated' => 'سازنده :name با موفقیت به‌روزرسانی شد',
    'manufacturer_deleted' => 'سازنده :name با موفقیت حذف شد',

    // -----------------------------------------------------------------
    // Supplier messages
    // -----------------------------------------------------------------
    'supplier_found' => 'تامین‌کننده :name یافت شد',
    'supplier_created' => 'تامین‌کننده :name با موفقیت ایجاد شد',
    'supplier_updated' => 'تامین‌کننده :name با موفقیت به‌روزرسانی شد',
    'supplier_deleted' => 'تامین‌کننده :name با موفقیت حذف شد',

    // -----------------------------------------------------------------
    // Status label messages
    // -----------------------------------------------------------------
    'status_label_found' => 'برچسب وضعیت :name یافت شد',
    'status_label_created' => 'برچسب وضعیت :name با موفقیت ایجاد شد',
    'status_label_updated' => 'برچسب وضعیت :name با موفقیت به‌روزرسانی شد',
    'status_label_deleted' => 'برچسب وضعیت :name با موفقیت حذف شد',

    // -----------------------------------------------------------------
    // Location messages
    // -----------------------------------------------------------------
    'location_found' => 'مکان :name یافت شد',
    'location_created' => 'مکان :name با موفقیت ایجاد شد',
    'location_updated' => 'مکان :name با موفقیت به‌روزرسانی شد',
    'location_deleted' => 'مکان :name با موفقیت حذف شد',

    // -----------------------------------------------------------------
    // Asset model messages
    // -----------------------------------------------------------------
    'asset_model_found' => 'مدل دارایی :name یافت شد',
    'asset_model_created' => 'مدل دارایی :name با موفقیت ایجاد شد',
    'asset_model_updated' => 'مدل دارایی :name با موفقیت به‌روزرسانی شد',
    'asset_model_deleted' => 'مدل دارایی :name با موفقیت حذف شد',

    // -----------------------------------------------------------------
    // Depreciation messages
    // -----------------------------------------------------------------
    'depreciation_found' => 'استهلاک :name یافت شد',
    'depreciation_created' => 'استهلاک :name با موفقیت ایجاد شد',
    'depreciation_updated' => 'استهلاک :name با موفقیت به‌روزرسانی شد',
    'depreciation_deleted' => 'استهلاک :name با موفقیت حذف شد',

    // -----------------------------------------------------------------
    // Group messages
    // -----------------------------------------------------------------
    'group_found' => 'گروه :name یافت شد',
    'group_created' => 'گروه :name با موفقیت ایجاد شد',
    'group_updated' => 'گروه :name با موفقیت به‌روزرسانی شد',
    'group_deleted' => 'گروه :name با موفقیت حذف شد',

    // -----------------------------------------------------------------
    // Maintenance messages
    // -----------------------------------------------------------------
    'maintenance_created' => 'عملیات نگهداری :name با موفقیت ایجاد شد',
    'maintenance_already_completed' => 'عملیات نگهداری :name قبلاً در تاریخ :completed_at تکمیل شده است',

    // -----------------------------------------------------------------
    // List messages
    // -----------------------------------------------------------------
    'list_assets' => 'تعداد :total دارایی یافت شد، در حال بازگرداندن :count مورد',
    'list_users' => 'تعداد :total کاربر یافت شد، در حال بازگرداندن :count مورد',
    'list_consumables' => 'تعداد :total قلم مصرفی یافت شد، در حال بازگرداندن :count مورد',
    'list_licenses' => 'تعداد :total مجوز یافت شد، در حال بازگرداندن :count مورد',
    'list_companies' => 'تعداد :total شرکت یافت شد، در حال بازگرداندن :count مورد',
    'list_categories' => 'تعداد :total دسته‌بندی یافت شد، در حال بازگرداندن :count مورد',
    'list_manufacturers' => 'تعداد :total سازنده یافت شد، در حال بازگرداندن :count مورد',
    'list_suppliers' => 'تعداد :total تامین‌کننده یافت شد، در حال بازگرداندن :count مورد',
    'list_status_labels' => 'تعداد :total برچسب وضعیت یافت شد، در حال بازگرداندن :count مورد',
    'list_locations' => 'تعداد :total مکان یافت شد، در حال بازگرداندن :count مورد',
    'list_asset_models' => 'تعداد :total مدل دارایی یافت شد، در حال بازگرداندن :count مورد',
    'list_depreciations' => 'تعداد :total استهلاک یافت شد، در حال بازگرداندن :count مورد',
    'list_groups' => 'تعداد :total گروه یافت شد، در حال بازگرداندن :count مورد',
    'list_maintenances' => 'تعداد :total عملیات نگهداری یافت شد، در حال بازگرداندن :count مورد',
    'list_activity' => 'تعداد :total رکورد گزارش فعالیت یافت شد، در حال بازگرداندن :count مورد',
    'list_accessories' => 'تعداد :total لوازم جانبی یافت شد، در حال بازگرداندن :count مورد',
    'list_maintenance_types' => 'تعداد :total نوع نگهداری یافت شد، در حال بازگرداندن :count مورد',
    'maintenance_type_created' => 'نوع نگهداری :name ایجاد شد.',
    'find_similar_models_identifier_required' => 'برای شناسایی مدل دارایی (AssetModel) مبدا، model_id یا model_name را ارائه دهید.',
    'find_similar_models_summary' => 'امتیازدهی به :total نامزد مشابه با :source انجام شد، در حال بازگرداندن :count مورد برتر.',

    // -----------------------------------------------------------------
    // Upload tools
    // -----------------------------------------------------------------
    'id_or_asset_tag_required' => 'برای شناسایی دارایی، ارائه شناسه (id) یا برچسب دارایی (asset_tag) الزامی است.',
    'upload_image_decode_failed' => 'مقدار image_base64 ارائه شده قابل رمزگشایی نیست. بررسی کنید که رشته معتبر base64 باشد.',
    'upload_image_tempfile_failed' => 'ذخیره موقت تصویر آپلود شده در یک فایل موقت سرور ناموفق بود.',
    'upload_image_save_failed' => 'پیوست تصویر ناموفق بود. علت: :error',
    'upload_image_success' => 'تصویر به دارایی :asset_tag پیوست شد.',
    'list_asset_notes' => 'تعداد :total یادداشت برای دارایی :asset_tag یافت شد، در حال بازگرداندن :count مورد',
    'list_uploads' => 'تعداد :total فایل آپلود شده برای :type یافت شد، در حال بازگرداندن :count مورد',
    'list_history' => 'تعداد :total رکورد تاریخچه برای :type یافت شد، در حال بازگرداندن :count مورد',

    // -----------------------------------------------------------------
    // Offboard user tool
    // -----------------------------------------------------------------
    'offboard_identifier_required' => 'برای شناسایی کاربری که باید خارج شود (Offboard)، نام کاربری یا نام به همراه نام خانوادگی را ارائه دهید.',
    'offboard_ambiguous_user' => 'بیش از یک کاربر با نام ارائه‌شده مطابقت دارد. از مدیر بپرسید کدام کاربر باید خارج شود و این ابزار را دوباره با نام کاربری او فراخوانی کنید.',
    'offboard_dry_run_message' => 'صرفاً پیش‌نمایش. هیچ تغییری اعمال نشده است. این ابزار را مجدداً با dry_run=false برای اجرا فراخوانی کنید.',
    'offboard_dry_run_summary' => 'پیش‌نمایش خروج برای :username: تعداد :assets دارایی، :accessories لوازم جانبی و :seats جایگاه مجوز آزاد خواهند شد.',
    'offboard_completed_message' => 'فرآیند خروج برای :username کامل شد. حساب کاربری به‌صورت نرم حذف شد.',
    'offboard_completed_summary' => 'فرآیند خروج :username انجام شد: تعداد :assets دارایی، :accessories لوازم جانبی و :seats جایگاه مجوز آزاد شدند و حساب کاربر به‌صورت نرم حذف شد.',
    'offboard_failed' => 'فرآیند خروج ناموفق بود و تغییرات بازگردانده شد. علت: :failures',
    'offboard_cross_company_blocked' => 'نمی‌توان کاربر :username را خارج کرد زیرا متعلق به یک یا چند شرکت است که شما به آن‌ها دسترسی ندارید. برای جلوگیری از بی‌سرپرست ماندن تخصیص‌های بین‌شرکتی، یک مدیر ارشد (superuser) باید این کاربر را خارج کند.',
    'fk_not_found' => 'هیچ رکوردی منطبق با :field = ":value" یافت نشد. نام صحیح را ارسال کنید، یا از شناسه عددی :field_id استفاده کنید.',
    'fk_ambiguous' => 'بیش از یک رکورد با :field = ":value" مطابقت دارد. برای رفع ابهام، شناسه عددی :id_field را ارسال کنید.',

    // -----------------------------------------------------------------
    // Transfer user assets tool
    // -----------------------------------------------------------------
    'transfer_identifier_required' => 'نام کاربری یا نام به همراه نام خانوادگی را برای کاربر :side ارائه دهید.',
    'transfer_user_not_found' => 'هیچ کاربری منطبق با مشخصات ارائه‌شده برای کاربر :side یافت نشد.',
    'transfer_ambiguous_user' => 'بیش از یک کاربر با مشخصات :side مطابقت دارد. از مدیر بپرسید کدام کاربر باید استفاده شود و این ابزار را دوباره با نام کاربری او فراخوانی کنید.',
    'transfer_same_user' => 'کاربر مبدا و مقصد باید متفاوت باشند.',
    'transfer_dry_run_message' => 'صرفاً پیش‌نمایش. هیچ تغییری اعمال نشده است. این ابزار را مجدداً با dry_run=false برای اجرا فراخوانی کنید.',
    'transfer_dry_run_summary' => 'پیش‌نمایش انتقال از :from به :to: تعداد :assets دارایی، :accessories لوازم جانبی و :seats جایگاه مجوز منتقل خواهند شد.',
    'transfer_completed_message' => 'انتقال از :from به :to کامل شد.',
    'transfer_completed_summary' => 'انتقال از :from به :to انجام شد: تعداد :assets دارایی، :accessories لوازم جانبی و :seats جایگاه مجوز منتقل شدند.',
    'transfer_non_reassignable_prompt' => ':count license seat(s) cannot be transferred because the license is marked non-reassignable (:names). Would you like to check them in instead? Once checked in, these seats stay unavailable and cannot be checked out to anyone else. Call this tool again with checkin_non_reassignable_seats=true to check them in, or =false to leave them with the source user.',
    'transfer_checked_in_suffix' => ':count non-reassignable license seat(s) were checked in. They stay unavailable: :names',
    'transfer_skipped_suffix' => ':count non-reassignable license seat(s) were left with the source user: :names',
    'transfer_failed' => 'انتقال ناموفق بود و تغییرات بازگردانده شد. علت: :failures',

];
