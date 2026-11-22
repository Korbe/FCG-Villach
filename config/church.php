<?php

/*
|--------------------------------------------------------------------------
| Church master data
|--------------------------------------------------------------------------
|
| Single source for the structured data (JSON-LD) in the page head and for /llms.txt.
| Texts here mirror the website; keep them in sync when the content changes.
|
*/

return [
    'name' => 'Freie Christengemeinde Villach',
    'alternate_name' => 'FCG Villach',
    'url' => 'https://fcg-villach.at',
    'locale' => 'de-AT',
    'timezone' => 'Europe/Vienna',
    'logo' => '/images/fcg-villach-logo-minimal.png',
    'description' => 'Freie Christengemeinde (Pfingstgemeinde) in Villach mit Gottesdiensten, Predigten, Veranstaltungen und Gemeinschaft.',
    'summary' => 'Freie Christengemeinde (Pfingstgemeinde) in Villach, Kärnten, Österreich. Gottesdienst jeden Sonntag um 10 Uhr, '
        .'Predigten zum Anhören, Heferl Café und Gemeinschaft für alle, ohne Anmeldung. '
        .'Teil der Freien Christengemeinde – Pfingstgemeinde in Österreich (FCGÖ), seit 2013 staatlich anerkannte Kirche.',

    'email' => 'office@fcg-villach.at',
    'telephone' => '+436505893093',
    'telephone_display' => '+43 650 5893093',

    'address' => [
        'street' => 'Vassacher Straße 28',
        'postal_code' => '9500',
        'city' => 'Villach',
        'region' => 'Kärnten',
        'country' => 'AT',
    ],
    'geo' => ['latitude' => 46.6260827, 'longitude' => 13.8433933],

    'member_of' => 'Freie Christengemeinde – Pfingstgemeinde in Österreich (FCGÖ)',

    /*
     * Regular events. "frequency": weekly | biweekly | monthly_first | null (on request, no fixed schedule).
     * "at_church": only true if the event is known to take place at the church address.
     * "path": page on which the event is described (also used for the event's @id).
     */
    'events' => [
        'gottesdienst' => [
            'name' => 'Gottesdienst',
            'label' => 'Jeden Sonntag um 10 Uhr',
            'description' => 'Lobpreis, Predigt und Gemeinschaft für die ganze Familie, mit Kindergottesdienst. Es ist keine Anmeldung erforderlich.',
            'frequency' => 'weekly',
            'day' => 'Sunday',
            'start' => '10:00',
            'end' => null,
            'at_church' => true,
            'path' => '/veranstaltungen',
            'image' => '/images/gottesdienst.jpg',
        ],
        'gemeindegebet' => [
            'name' => 'Gemeindegebet',
            'label' => 'Jeden Montag um 10 Uhr',
            'description' => 'Gemeinsames Gebet für Anliegen aus Gemeinde und Gesellschaft.',
            'frequency' => 'weekly',
            'day' => 'Monday',
            'start' => '10:00',
            'end' => null,
            'at_church' => false,
            'path' => '/veranstaltungen',
            'image' => null,
        ],
        'heferl-cafe' => [
            'name' => 'Heferl Café',
            'label' => 'Jeden ersten Freitag im Monat, 14 bis 18 Uhr',
            'description' => 'Gemütliches Zusammenkommen bei Torte, Kaffee und pikanten Kleinigkeiten im Erdgeschoss der FCG Villach. '
                .'Frei zugänglich für jeden, alles auf freiwillige Spende.',
            'frequency' => 'monthly_first',
            'day' => 'Friday',
            'start' => '14:00',
            'end' => '18:00',
            'at_church' => true,
            'path' => '/heferlcafe',
            'image' => '/images/heferl/team.jpg',
        ],
        'bibelstunde' => [
            'name' => 'Bibelstunde',
            'label' => 'Alle 14 Tage mittwochs um 16:30 Uhr',
            'description' => 'Gemeinsames Studium der Bibel in entspannter Runde.',
            'frequency' => 'biweekly',
            'day' => 'Wednesday',
            'start' => '16:30',
            'end' => null,
            'at_church' => false,
            'path' => '/veranstaltungen',
            'image' => null,
        ],
        'hauskreis' => [
            'name' => 'Hauskreis Erika',
            'label' => 'Alle 14 Tage mittwochs um 15 Uhr',
            'description' => 'Kleiner Kreis zum Austausch über Glauben und Alltag.',
            'frequency' => 'biweekly',
            'day' => 'Wednesday',
            'start' => '15:00',
            'end' => null,
            'at_church' => false,
            'path' => '/veranstaltungen',
            'image' => null,
        ],
        'gebet-seelsorge' => [
            'name' => 'Gebet & Seelsorge',
            'label' => 'Auf Anfrage, jederzeit',
            'description' => 'Persönliche Gespräche und Fürbitte, ganz nach Bedarf.',
            'frequency' => null,
            'day' => null,
            'start' => null,
            'end' => null,
            'at_church' => false,
            'path' => '/veranstaltungen',
            'image' => null,
        ],
    ],

    /*
     * Public pages by Inertia component: name, path and description.
     */
    'pages' => [
        'Public/Home' => ['path' => '/', 'name' => 'Freie Christengemeinde in Villach',
            'description' => 'Startseite: Gottesdienst, neueste Predigt, Neuigkeiten, Veranstaltungen und Team der FCG Villach.'],
        'Public/About' => ['path' => '/about', 'name' => 'Über uns: Leiterteam & Glaube',
            'description' => 'Das Leiterteam der Freien Christengemeinde Villach und woran wir glauben.'],
        'Public/Events' => ['path' => '/veranstaltungen', 'name' => 'Veranstaltungen & Gottesdienst',
            'description' => 'Gottesdienst, Gemeindegebet, Heferl Café, Bibelstunde und Hauskreis mit Terminen und Ansprechpartnern.'],
        'Public/HeferlCafe' => ['path' => '/heferlcafe', 'name' => 'Heferl Café Villach',
            'description' => 'Jeden 1. Freitag im Monat von 14 bis 18 Uhr bei Torte und Kaffee, alles auf freiwillige Spende.'],
        'Public/Blog' => ['path' => '/predigten', 'name' => 'Predigten anhören',
            'description' => 'Die neuesten Predigten der FCG Villach als Audio.'],
        'Public/BlogArchive' => ['path' => '/predigten/archiv', 'name' => 'Predigten-Archiv',
            'description' => 'Alle Predigten der FCG Villach zum Nachhören.'],
        'Public/Contact' => ['path' => '/kontakt', 'name' => 'Kontakt & Anfahrt',
            'description' => 'Telefon, E-Mail und Anfahrt zur Vassacher Straße 28 in 9500 Villach.'],
        'Public/Donate' => ['path' => '/spenden', 'name' => 'Spenden & Unterstützen',
            'description' => 'Die FCG Villach finanziert sich ausschließlich aus Spenden.'],
        'Public/Imprint' => ['path' => '/impressum', 'name' => 'Impressum',
            'description' => 'Impressum und Anbieterkennzeichnung der Freien Christengemeinde Villach.'],
        'Public/PrivacyPolicy' => ['path' => '/datenschutz', 'name' => 'Datenschutzerklärung',
            'description' => 'Informationen zu Datenverarbeitung, Cookies, Google Analytics und den Rechten der Besucher.'],
    ],
];
