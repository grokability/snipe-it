<?php

return [

    'does_not_exist' => 'Az alkatrész nem létezik.',

    'create' => [
        'error' => 'Összetevő nem jött létre, próbálkozz újra.',
        'success' => 'Az alkatrész sikeresen létrejött.',
    ],

    'update' => [
        'error' => 'Az alkatrész nem frissült, próbálkozz újra',
        'success' => 'Az alkatrész sikeresen létrejött.',
    ],

    'restore' => [
        'error' => 'Az alkatrész visszaállítása sikertelen, kérjük próbálja meg újra!',
        'success' => 'Alkatrész sikeresen visszaállítva.',
    ],

    'delete' => [
        'confirm' => 'Biztosan törölni szeretnéd az alkatrészt?',
        'error' => 'Probléma támadt a alkatrész törlésével. Próbálkozzon újra.',
        'success' => 'Az alkatrész sikeresen törlődött.',
        'error_qty' => 'Néhány ilyen típusú alkatrész még ki van adva. Kérjük, előbb végezze el azok visszavételét, majd próbálja újra.',
    ],

    'checkout' => [
        'error' => 'Az alkatrész nem lett kiadva, próbálkozz újra',
        'success' => 'Az alkatrész sikeresen kiadva.',
        'user_does_not_exist' => 'Érvénytelen felhasználó. Kérem, próbálja újra.',
        'unavailable' => 'Nem marad elég alkatrész: :remaining marad, :requested igényelve ',
    ],

    'bulk' => [
        'no_components_selected' => 'Nincs kiválasztott alkatrész.',
        'no_action_selected' => 'Válasszon egy műveletet a lenyílő menüből!',
        'no_fields_updated' => 'Nincsenek mezők megváltoztak, így semmi sem frissült.',
        'skipped_unauthorized' => ':count alkatrész át lett ugorva, mert nincsen engedélye a szerkesztésükre.',

        'update' => [
            'success' => ':count alkatrész frissítve.|:count alkatrész frissítve.',
            'none_updated' => 'A kiválasztott alkatrészt nem lehetett frissíteni. Részletek alább láthatók.|Egyik kiválasztott alkatrészt sem lehetett frissíteni. Részletek alább láthatók.',
        ],

        'delete' => [
            'success' => ':count alkatrész törölve.|:count alkatrész törölve.',
            'partial_success' => ':count alkatrész törölve lett. A többivel kapcsolatos hibák alább láthatók.|:count alkatrész törölve lett. A többivel kapcsolatos hibák alább láthatók.',
        ],

        'restore' => [
            'success' => ':count alkatrész visszaállítva.|:count alkatrész visszaállítva.',
        ],

        'checkin_selected' => [
            'no_rows_selected' => 'Nincs kiválasztva kiadott alkatrész.',
            'success' => ':unit_count alkatrész visszavéde :count kiadásból.|:unit_count alkatrész visszavéde :count kiadásból.',
        ],
    ],

    'checkin' => [
        'error' => 'Az alkatrész nem lett visszavéve, próbálkozz újra',
        'success' => 'Az alkatrész sikeresen visszavéve.',
        'user_does_not_exist' => 'Érvénytelen felhasználó. Kérem, próbálja újra.',
    ],

];
