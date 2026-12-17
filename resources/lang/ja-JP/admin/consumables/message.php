<?php

return [

    'invalid_category_type' => '消耗品カテゴリを選択してください。',
    'does_not_exist' => '消耗品は存在しません。',

    'create' => [
        'error' => '消耗品は作成できませんでした。もう一度試して下さい。',
        'success' => '消耗品の作成に成功しました。',
    ],

    'update' => [
        'error' => '消耗品の更新に失敗しました。もう一度試して下さい。',
        'success' => '消耗品の更新に成功しました。',
    ],

    'delete' => [
        'confirm' => 'この消耗品を削除しますか？',
        'error' => '消耗品の削除に失敗しました。もう一度試して下さい。',
        'success' => '消耗品は削除されました。',
        'bulk_success' => '消耗品を削除しました。|消耗品:count件を削除しました。',
        'partial_success' => '消耗品:count件を削除しましたが、削除できなかったものがあります。詳細は下を確認してください。|消耗品:count件を削除しましたが、削除できなかったものがあります。詳細は下を確認してください。',
    ],

    'checkout' => [
        'error' => '消耗品はチェックアウトできませんでした。もう一度試して下さい。',
        'success' => '消耗品はチェックアウトに成功しました。',
        'user_does_not_exist' => '利用者が正しくありません。もう一度試して下さい。',
        'unavailable' => 'このチェックアウトに十分な消耗品がありません。残りの数量を確認してください。 ',
    ],

    'consumed' => [
        'success' => '払い出しを消費済みにしました。',
        'bulk_success' => ':count件の払い出しを消費済みにしました。|:count件の払い出しを消費済みにしました。',
        'already' => 'その払い出しはすでに消費済みです。',
        'error' => '払い出しを消費済みにできませんでした。もう一度お試しください。',
        'no_rows_selected' => '有効な払い出しが選択されていません。',
    ],

    'checkin' => [
        'error' => '消耗品はチェックインされませんでした。もう一度試して下さい。',
        'success' => '消耗品はチェックインされました。',
        'user_does_not_exist' => '利用者が正しくありません。もう一度試して下さい。',
    ],

    'restore' => [
        'error' => '消耗品を復元できませんでした。もう一度お試しください',
        'success' => '消耗品を復元しました。',
    ],

    'bulk' => [
        'no_consumables_selected' => '消耗品が選択されていません。',
        'no_action_selected' => 'ドロップダウンから操作を選択してください。',
        'no_fields_updated' => 'フィールドが選択されていないため、更新されませんでした。',
        'skipped_unauthorized' => '更新する権限がないため、消耗品:count件をスキップしました。',
        'consumed_appended' => ':count outstanding distribution was marked consumed.|:count outstanding distributions were marked consumed.',

        'update' => [
            'success' => '消耗品:count件を更新しました。|消耗品:count件を更新しました。',
            'none_updated' => '選択した消耗品を更新できませんでした。詳細は下のエラーを確認してください。|選択した消耗品をどれも更新できませんでした。詳細は下のエラーを確認してください。',
        ],

        'restore' => [
            'success' => '消耗品:count件を復元しました。|消耗品:count件を復元しました。',
        ],
    ],
];
