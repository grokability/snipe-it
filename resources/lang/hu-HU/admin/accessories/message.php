<?php

return [

    'does_not_exist' => 'A tartozék [:id] nem létezik.',
    'not_found' => 'A tartozék nem található.',
    'assoc_users' => 'Ebből a tartozékból jelenleg :count db van kiadva felhasználóknak. Kérem vegyen vissza tartozékot és próbálja újra! ',

    'create' => [
        'error' => 'A tartozék nem jött létre, kérem, próbálja újra!',
        'success' => 'A tartozék sikeresen létrejött.',
    ],

    'update' => [
        'error' => 'A tartozékot nem sikerült frissíteni, kérem, próbálja újra!',
        'success' => 'A tartozék sikeresen frissült.',
    ],

    'delete' => [
        'confirm' => 'Biztosan törölni akarja ezt a tartozékot?',
        'error' => 'A tartozék törlése közben probléma merült fel, kérjük, próbálja újra!',
        'success' => 'A tartozék sikeresen törlődött.',
        'bulk_success' => 'Tartozék sikeresen törölve.|:count tartozék sikeresen törölve.',
        'partial_success' => ':count tartozék sikeresen törölve lett, de néhányat nem lehetett törölni. Részletek alább láthatók.|:count tartozék sikeresen törölve lett, de néhányat nem lehetett törölni. Részletek alább láthatók.',
    ],

    'checkout' => [
        'error' => 'A tartozékot nem sikerült kiadni, kérem, próbálja újra!',
        'success' => 'A tartozék sikeresen kiadva.',
        'unavailable' => 'A tartozékot nem lehet kiadni. Ellenőrizd a kiadható mennyiséget',
        'user_does_not_exist' => 'Érvénytelen felhasználó. Kérem, próbálja újra!',
        'checkout_qty' => [
            'lte' => 'Jelenleg csak egy elérhető tartozék van ebből a típusból, Ön pedig :checkout_qty darabot próbál kiadni. Kérjük, módosítsa a kiadni kívánt mennyiséget, vagy növelje a tartozék készletét, majd próbálja újra.|Jelenleg :number_currently_remaining darab elérhető tartozék van ebből a típusból, Ön pedig :checkout_qty darabot próbál kiadni. Kérjük, módosítsa a kiadni kívánt mennyiséget, vagy növelje a tartozék készletét, majd próbálja újra.',
        ],

    ],

    'checkin' => [
        'error' => 'A tartozékot nem sikerült visszavenni, kérem, próbálja újra!',
        'success' => 'A tartozék sikeresen visszavéve.',
        'user_does_not_exist' => 'Érvénytelen felhasználó. Kérem, próbálja újra!',
    ],

    'restore' => [
        'error' => 'A tartozékot nem lehetett visszaállítani. Próbálkozzon újra!',
        'success' => 'Tartozék sikeresen visszaállítva.',
    ],

    'bulk' => [
        'no_accessories_selected' => 'Nincs kiválasztott tartozék.',
        'no_action_selected' => 'Válasszon egy műveletet a lenyílő menüből.',
        'no_fields_updated' => 'Nincsenek mezők megváltoztak, így semmi sem frissült.',
        'skipped_unauthorized' => ':count tartozék át lett ugorva, mert nincsen engedélye a szerkesztésükre.',

        'update' => [
            'success' => ':count tartozék frissítve.|:count tartozék frissítve.',
            'none_updated' => 'A kiválasztott tartozékot nem lehetett frissíteni. Részletek alább láthatók.|Egyik kiválasztott tartozékot sem lehetett frissíteni. Részletek alább láthatók.',
        ],

        'restore' => [
            'success' => ':count tartozék visszaállítva.|:count tartozék visszaállítva.',
        ],

        'checkin_selected' => [
            'no_rows_selected' => 'Nincs kiválasztott kiadott tartozék.',
            'success' => ':count kiadott tartozék visszavéve.|:count kiadott tartozék visszavéve.',
        ],

        'checkout' => [
            'nothing_selectable' => 'Egyik kiválasztott tartozékot sem lehet kiadni. Archivált tartozékok és olyan tartozékok, amelyekből nincs egyetlen rendelkezésre álló egység sem, ki lettek hagyva.',
            'excluded_notice' => 'A következő tartozékok ki lettek hagyva a kiadásból, mert archiválásra kerültek, vagy nincsen elérhető egység belőlük:',
            'skipped_archived' => ':name ki lett hagyva, mert archivált.',
            'skipped_unavailable' => ':name ki lett hagyva, mert nincs belőle rendelkezésre álló egység.',
            'skipped_company_mismatch' => ':name ki lett hagyva, mert másik céghez (:item_company) tartozik, mint a kiválasztott cél.',
            'summary' => ':checked_out tartozék kiadva az elérhető :total darabból.',
        ],
    ],
];
