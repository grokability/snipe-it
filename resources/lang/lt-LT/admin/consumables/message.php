<?php

return [

    'invalid_category_type' => 'Kategorija turi būti eksploatacinių medžiagų kategorija.',
    'does_not_exist' => 'Tokios eksploatacinės medžiagos nėra.',

    'create' => [
        'error' => 'Eksploatacinė medžiaga nebuvo sukurta, bandykite dar kartą.',
        'success' => 'Eksploatacinė medžiaga sėkmingai sukurta.',
    ],

    'update' => [
        'error' => 'Eksploatacinė medžiaga nebuvo atnaujinta, bandykite dar kartą',
        'success' => 'Eksploatacinė medžiaga sėkmingai atnaujinta.',
    ],

    'delete' => [
        'confirm' => 'Ar tikrai norite ištrinti šią eksploatacinę medžiagą?',
        'error' => 'Bandant ištrinti eksploatacinę medžiagą įvyko klaida. Bandykite dar kartą.',
        'success' => 'Eksploatacinė medžiaga sėkmingai ištrinta.',
        'bulk_success' => 'Eksploatacinė medžiaga sėkmingai ištrinta.|Eksploatacinės medžiagos (:count) sėkmingai ištrintos.',
        'partial_success' => ':count eksploatacinė medžiaga buvo sėkmingai ištrinta, tačiau kitų ištrinti nepavyko. Daugiau informacijos rasite žemiau.|Eksploatacinės medžiagos (:count) buvo sėkmingai ištrintos, tačiau kitų ištrinti nepavyko. Daugiau informacijos rasite žemiau.',
    ],

    'checkout' => [
        'error' => 'Eksploatacinė medžiaga nebuvo išduota, bandykite dar kartą',
        'success' => 'Eksploatacinė medžiaga sėkmingai išduota.',
        'user_does_not_exist' => 'Neteisingas naudotojas. Bandykite dar kartą.',
        'unavailable' => 'Šiam išdavimui nepakanka eksploatacinių medžiagų. Patikrinkite likutį. ',
    ],

    'consumed' => [
        'success' => 'Išdavimas pažymėtas kaip sunaudotas.',
        'bulk_success' => ':count išdavimas buvo pažymėtas kaip sunaudotas.|Išdavimai (:count) buvo pažymėti kaip sunaudoti.',
        'already' => 'Šis išdavimas jau buvo pažymėtas kaip sunaudotas.',
        'error' => 'Nepavyko pažymėti išdavimo kaip sunaudoto, bandykite dar kartą.',
        'no_rows_selected' => 'Nebuvo pasirinktas joks tinkamas išdavimas.',
    ],

    'checkin' => [
        'error' => 'Eksploatacinė medžiaga nebuvo paimta, bandykite dar kartą',
        'success' => 'Eksploatacinė medžiaga sėkmingai paimta.',
        'user_does_not_exist' => 'Neteisingas naudotojas. Bandykite dar kartą.',
    ],

    'restore' => [
        'error' => 'Eksploatacinė medžiaga nebuvo atkurta, bandykite dar kartą',
        'success' => 'Eksploatacinė medžiaga sėkmingai atkurta.',
    ],

    'bulk' => [
        'no_consumables_selected' => 'Nepasirinkta jokių eksploatacinių medžiagų.',
        'no_action_selected' => 'Pasirinkite veiksmą iš išskleidžiamojo sąrašo.',
        'no_fields_updated' => 'Jokie laukai nebuvo pakeisti, todėl niekas nebuvo atnaujinta.',
        'skipped_unauthorized' => 'Eksploatacinės medžiagos (:count) buvo praleistos, nes neturite teisės jų atnaujinti.',
        'consumed_appended' => ':count neapdorotas išdavimas buvo pažymėtas kaip sunaudotas.|Neapdoroti išdavimai (:count) buvo pažymėti kaip sunaudoti.',

        'update' => [
            'success' => 'Buvo atnaujinta :count eksploatacinė medžiaga.|Buvo atnaujintos :count eksploatacinės medžiagos.',
            'none_updated' => 'Pasirinktos eksploatacinės medžiagos nepavyko atnaujinti. Daugiau informacijos rasite žemiau pateiktuose klaidų pranešimuose.| Nepavyko atnaujinti nė vienos iš pasirinktų eksploatacinių medžiagų. Daugiau informacijos rasite žemiau pateiktuose klaidų pranešimuose.',
        ],

        'restore' => [
            'success' => 'Buvo atkurta :count eksploatacinė medžiaga.|Buvo atkurtos :count eksploatacinės medžiagos.',
        ],
    ],
];
