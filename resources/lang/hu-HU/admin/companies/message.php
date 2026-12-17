<?php

return [
    'does_not_exist' => 'A vállalat nem létezik.',
    'deleted' => 'Törölt cég',
    'assoc_users' => 'Ez a vállalat jelenleg legalább egy elemhez (hely, felhasználó, licence, eszköz, stb.) társítva van, így nem lehet törölni. Kérjük, frissítse a modelleket úgy, hogy ne hivatkozzon erre a vállalatra, és próbálkozzon újra. ',
    'create' => [
        'error' => 'A vállalat nem jött létre, próbálkozz újra.',
        'success' => 'Vállalat sikeresen létrehozva.',
    ],
    'update' => [
        'error' => 'A vállalat nem frissült, próbálkozz újra',
        'success' => 'Vállalat sikereresen frissítve.',
    ],
    'delete' => [
        'confirm' => 'Biztosan törölni szeretnéd a vállalatot?',
        'error' => 'Probléma támadt a vállalat törlésével. Próbálkozz újra.',
        'success' => 'A vállalat sikeresen törölve lett.',
        'bulk_success' => 'Vállalat sikeresen törölve.|:count vállalat sikeresen törölve.',
        'partial_success' => 'Vállalat sikeresen törölve. További információk lejjebb találhatók.|:count vállalat sikeresen törölve. További információk lejjebb találhatók.',
    ],
    'webhook_fields_require_superuser' => 'Webhook konfigurációs mezőket (:fields) csak superuserek módosíthatnak.',
];
