<?php

return [

    'invalid_category_type' => 'A kategóriának fogyóeszköz típusúnak kell lennie.',
    'does_not_exist' => 'A fogyóeszköz nem létezik.',

    'create' => [
        'error' => 'Fogyóeszköz létrehozása sikertelen, próbálja újra.',
        'success' => 'Fogyóeszköz sikeresen létrehozva.',
    ],

    'update' => [
        'error' => 'A fogyóeszközt nem sikerült frissíteni, próbálja újra',
        'success' => 'Fogyóeszköz sikeresen frissítve.',
    ],

    'delete' => [
        'confirm' => 'Biztosan törli ezt a fogyóeszközt?',
        'error' => 'Hiba történt a fogyóeszköz törlése során. Próbálja újra.',
        'success' => 'A kellék sikeresen törölve lett.',
        'bulk_success' => 'Fogyóeszköz sikeresen törölve.|:count fogyóeszköz sikeresen törölve.',
        'partial_success' => ':count fogyóeszköz sikeresen törölve lett, de néhányat nem lehetett törölni. Részletek alább láthatók.|:count fogyóeszköz sikeresen törölve lett, de néhányat nem lehetett törölni. Részletek alább láthatók.',
    ],

    'checkout' => [
        'error' => 'A fogyóeszköz nem lett kiadva, próbálkozzon újra',
        'success' => 'Fogyóeszköz sikeresen kiadva.',
        'user_does_not_exist' => 'Érvénytelen felhasználó. Kérem, próbálja újra.',
        'unavailable' => 'Nincs elegendő fogyóeszköz amit ki lehetne adni. Ellenőrizd a kiadható mennyiséget. ',
    ],

    'consumed' => [
        'success' => 'Egység felhasználtnak jelölve.',
        'bulk_success' => ':count egység felhasználtnak jelölve.|:count egység felhasználtnak jelölve.',
        'already' => 'Ez az egység már fel lett használva.',
        'error' => 'Nem sikerült az egységet felhasználtnak jelölni, kérjük próbálja meg újra!',
        'no_rows_selected' => 'Nincs érvényes kiválasztott fogyóeszköz.',
    ],

    'checkin' => [
        'error' => 'A fogyóeszköz nem lett visszavéve, próbálkozzon újra',
        'success' => 'A kellék sikeresen visszavéve.',
        'user_does_not_exist' => 'Érvénytelen felhasználó. Kérem, próbálja újra.',
    ],

    'restore' => [
        'error' => 'Nem sikerült visszaállítani a fogyóeszközt, kérjük próbálja meg újra!',
        'success' => 'Fogyóeszköz sikeresen visszaállítva.',
    ],

    'bulk' => [
        'no_consumables_selected' => 'Nincs kiválasztott fogyóeszköz.',
        'no_action_selected' => 'Válasszon egy műveletet a lenyílő menüből.',
        'no_fields_updated' => 'Nincsenek mezők megváltoztak, így semmi sem frissült.',
        'skipped_unauthorized' => ':count fogyóeszköz át lett ugorva, mert nincsen engedélye a szerkesztésükre.',
        'consumed_appended' => ':count egység felhasználtnak jelölve.|:count egység felhasználtnak jelölve.',

        'update' => [
            'success' => ':count fogyóeszköz frissítve.|:count fogyóeszköz frissítve.',
            'none_updated' => 'A kiválasztott fogyóeszközt nem lehetett frissíteni. Részletek alább láthatók.|Egyik kiválasztott fogyóeszközt sem lehetett frissíteni. Részletek alább láthatók.',
        ],

        'restore' => [
            'success' => ':count fogyóeszköz visszaállítva.|:count fogyóeszköz visszaállítva.',
        ],
    ],
];
