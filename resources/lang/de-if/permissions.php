<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Permissions
    |--------------------------------------------------------------------------
    | The following language lines are used in the user permissions system.
    | Each permission has a 'name' and a 'note' that describes
    | the permission in detail.
    |
    | DO NOT edit the keys (left-hand side) of each permission as these are
    | used throughout the system for translations.
    |---------------------------------------------------------------------------
    */

    'superuser' => [
        'name' => 'Superbenutzer',
        'note' => 'Legt fest, ob der Benutzer vollen Zugriff auf alle Aspekte des Administrators hat. Diese Einstellung überschreibt ALLE spezifischeren und restriktiveren Berechtigungen im gesamten System. ',
    ],
    'admin' => [
        'name' => 'Admin-Zugriff',
        'note' => 'Legt fest, ob der Benutzer Zugriff auf die meisten Aspekte des Systems AUSSER in den Systemeinstellungen hat. Diese Benutzer werden in der Lage sein, Benutzer, Standorte, Kategorien, etc, zu verwalten, aber SIND beschränkt durch die Volle Unterstützung für mehrere Unternehmen, wenn es aktiviert ist.',
    ],

    'import' => [
        'name' => 'CSV-Import',
        'note' => 'Dies wird Benutzern erlauben zu importieren, auch wenn der Zugriff auf Benutzer, Assets, usw. an anderer Stelle verweigert wird.',
    ],

    'reports' => [
        'name' => 'Berichtszugriff',
        'note' => 'Legt fest, ob der Benutzer Zugriff auf den Reports-Abschnitt der Anwendung hat.',
    ],

    'assets' => [
        'name' => 'Assets',
        'note' => 'Gewährt Zugriff auf den Abschnitt Assets der Anwendung. ',
    ],

    'assetsview' => [
        'name' => 'Asset ansehen',
        'note' => 'Note that users with this permission will also be able to see (not modify or delete) files uploaded to the asset model as well. This is to make it easier to share common documents like user manuals across assets without having to upload them to every asset, and to avoid having to grant the user permission to modify asset files. Users with this permission will also be able to view edit and checkin history.',
    ],

    'assetscreate' => array (
  'name' => 'Create New Assets',
),

    'assetsedit' => array (
  'name' => 'Edit Assets',
),

    'assetsdelete' => array (
  'name' => 'Delete Assets',
),

    'assetscheckin' => array (
  'name' => 'Check In',
  'note' => 'Check assets back into inventory that are currently checked out.',
),

    'assetscheckout' => array (
  'name' => 'Check Out',
  'note' => 'Assign assets in inventory by checking them out.',
),

    'assetsaudit' => array (
  'name' => 'Audit Assets',
  'note' => 'Allows the user to mark an asset as physically inventoried.',
),

    'assetsviewrequestable' => [
        'name' => 'Anforderbare Assets anzeigen',
        'note' => 'Ermöglicht dem Benutzer, Assets anzusehen, die als anforderbar markiert sind.',
    ],

    'assetsviewencrypted-custom-fields' => array (
  'name' => 'View Encrypted Custom Fields',
  'note' => 'Allows the user to view and modify encrypted custom fields on assets.',
),

    'accessories' => [
        'name' => 'Zubehör',
        'note' => 'Gewährt Zugriff auf den Abschnitt Zubehör der Anwendung.',
    ],

    'accessoriesview' => array (
  'name' => 'View Accessories',
),
    'accessoriescreate' => array (
  'name' => 'Create New Accessories',
),
    'accessoriesedit' => array (
  'name' => 'Edit Accessories',
),
    'accessoriesdelete' => array (
  'name' => 'Delete Accessories',
),
    'accessoriescheckout' => array (
  'name' => 'Check Out Accessories',
  'note' => 'Assign accessories in inventory by checking them out.',
),
    'accessoriescheckin' => array (
  'name' => 'Check In Accessories',
  'note' => 'Check accessories back into inventory that are currently checked out.',
),
    'accessoriesfiles' => [
        'name' => 'Zubehördateien verwalten',
        'note' => 'Ermöglicht dem Benutzer, mit Zubehör verbundene Dateien hochzuladen, herunterzuladen und zu löschen. (Dies ist nur bei Zugriffsrechten oder höher sinnvoll.)',
    ],

    'assetsfiles' => [
        'name' => 'Asset-Dateien verwalten',
        'note' => 'Ermöglicht dem Benutzer, mit Assets verbundene Dateien hochzuladen, herunterzuladen und zu löschen. (Dies ist nur bei Zugriffsrechten oder höher sinnvoll.)',
    ],

    'usersfiles' => [
        'name' => 'Benutzerdateien verwalten',
        'note' => 'Ermöglicht dem Benutzer, mit Benutzern verbundene Dateien hochzuladen, herunterzuladen und zu löschen. (Dies ist nur bei Zugriffsrechten oder höher sinnvoll.)',
    ],

    'modelsfiles' => [
        'name' => 'Modelldateien verwalten',
        'note' => 'Ermöglicht dem Benutzer, Dateien zu hochzuladen, herunterzuladen und zu löschen, die mit Asset-Modellen in der Modellansicht und in der Detailansicht verknüpft sind. (Dies macht nur mit Ansichtsberechtigungen oder höher.)',
    ],

    'departmentsfiles' => [
        'name' => 'Abteilungsdateien verwalten',
        'note' => 'Ermöglicht dem Benutzer, mit Abteilungen verbundene Dateien hochzuladen, herunterzuladen und zu löschen. (Dies ist nur bei Zugriffsrechten oder höher sinnvoll.)',
    ],

    'suppliersfiles' => [
        'name' => 'Lieferantendateien verwalten',
        'note' => 'Ermöglicht dem Benutzer, mit Lieferanten verbundene Dateien hochzuladen, herunterzuladen und zu löschen. (Dies ist nur bei Zugriffsrechten oder höher sinnvoll.)',
    ],

    'locationsfiles' => [
        'name' => 'Standortdateien verwalten',
        'note' => 'Ermöglicht dem Benutzer, mit Standorten verbundene Dateien hochzuladen, herunterzuladen und zu löschen. (Dies ist nur bei Zugriffsrechten oder höher sinnvoll.)',
    ],

    'companiesfiles' => [
        'name' => 'Unternehmensdateien verwalten',
        'note' => 'Ermöglicht dem Benutzer, mit Unternehmen verbundene Dateien hochzuladen, herunterzuladen und zu löschen. (Dies ist nur bei Zugriffsrechten oder höher sinnvoll.)',
    ],

    'consumablesfiles' => [
        'name' => 'Verbrauchsdateien verwalten',
        'note' => 'Ermöglicht dem Benutzer, mit Verbrauchsmaterialien verbundene Dateien hochzuladen, herunterzuladen und zu löschen. (Dies ist nur bei Zugriffsrechten oder höher sinnvoll.)',
    ],

    'consumables' => [
        'name' => 'Verbrauchsmaterialien',
        'note' => 'Gewährt Zugriff auf den Bereich Verbrauchsmaterialien der Anwendung.',
    ],
    'consumablesview' => array (
  'name' => 'View Consumables',
),
    'consumablescreate' => array (
  'name' => 'Create New Consumables',
),
    'consumablesedit' => array (
  'name' => 'Edit Consumables',
),
    'consumablesdelete' => array (
  'name' => 'Delete Consumables',
),
    'consumablescheckout' => array (
  'name' => 'Check Out Consumables',
  'note' => 'Assign consumables in inventory by checking them out.',
),

    'licenses' => [
        'name' => 'Lizenzen',
        'note' => 'Gewährt Zugriff auf den Abschnitt Lizenzen der Anwendung.',
    ],
    'licensesview' => array (
  'name' => 'View Licenses',
),
    'licensescreate' => array (
  'name' => 'Create New Licenses',
),
    'licensesedit' => array (
  'name' => 'Edit Licenses',
),
    'licensesdelete' => array (
  'name' => 'Delete Licenses',
),
    'licensescheckout' => [
        'name' => 'Lizenzen zuweisen',
        'note' => 'Ermöglicht dem Benutzer, Assets oder Benutzern Lizenzen zuzuweisen.',
    ],
    'licensescheckin' => array (
  'name' => 'Unassign Licenses',
  'note' => 'Allows the user to unassign licenses from assets or users.',
),
    'licensesfiles' => array (
  'name' => 'Manage License Files',
  'note' => 'Allows the user to upload, download, and delete files associated with licenses.',
),
    'componentsfiles' => [
        'name' => 'Komponentendateien Verwalten',
        'note' => 'Ermöglicht dem Benutzer das Hochladen, Herunterladen und Löschen in Verbindung mit Komponenten.',
    ],

    'licenseskeys' => array (
  'name' => 'Manage License Keys',
  'note' => 'Allows the user to view product keys associated with licenses.',
),
    'components' => [
        'name' => 'Komponenten',
        'note' => 'Gewährt Zugriff auf den Bereich "Komponenten" in der Anwendung.',
    ],
    'componentsview' => array (
  'name' => 'View Components',
),
    'componentscreate' => array (
  'name' => 'Create New Components',
),
    'componentsedit' => array (
  'name' => 'Edit Components',
),
    'componentsdelete' => array (
  'name' => 'Delete Components',
),

    'componentscheckout' => array (
  'name' => 'Check Out Components',
  'note' => 'Assign components in inventory by checking them out.',
),
    'componentscheckin' => array (
  'name' => 'Check In Components',
  'note' => 'Check components back into inventory that are currently checked out.',
),
    'kits' => [
        'name' => 'Vordefinierte Kits',
        'note' => 'Gewährt Zugriff auf den Abschnitt "Vordefinierte Kits" in der Anwendung.',
    ],
    'kitsview' => array (
  'name' => 'View Predefined Kits',
),
    'kitscreate' => array (
  'name' => 'Create New Predefined Kits',
),
    'kitsedit' => array (
  'name' => 'Edit Predefined Kits',
),
    'kitsdelete' => array (
  'name' => 'Delete Predefined Kits',
),
    'users' => [
        'name' => 'Benutzer',
        'note' => 'Gewährt Zugriff auf den Bereich "Benutzer" in der Anwendung.',
    ],
    'usersview' => [
        'name' => 'Benutzer anzeigen',
        'note' => 'Note that users with this permission will also be able to see (not modify or delete) files uploaded to the user as well. Users with this permission will also be able to view edit and checkin history.',
    ],
    'userscreate' => array (
  'name' => 'Create New Users',
),
    'usersedit' => array (
  'name' => 'Edit Users',
),
    'usersdelete' => array (
  'name' => 'Delete Users',
),
    'models' => [
        'name' => 'Modelle',
        'note' => 'Gewährt Zugriff auf den Bereich "Modelle" in der Anwendung.',
    ],
    'modelsview' => array (
  'name' => 'View Models',
),

    'modelscreate' => array (
  'name' => 'Create New Models',
),
    'modelsedit' => array (
  'name' => 'Edit Models',
),
    'modelsdelete' => array (
  'name' => 'Delete Models',
),
    'categories' => [
        'name' => 'Kategorien',
        'note' => 'Gewährt Zugriff auf den Bereich "Kategorien" in der Anwendung.',
    ],
    'categoriesview' => array (
  'name' => 'View Categories',
),
    'categoriescreate' => array (
  'name' => 'Create New Categories',
),
    'categoriesedit' => array (
  'name' => 'Edit Categories',
),
    'categoriesdelete' => array (
  'name' => 'Delete Categories',
),
    'departments' => [
        'name' => 'Abteilungen',
        'note' => 'Gewährt Zugriff auf den Bereich "Abteilungen" in der Anwendung.',
    ],
    'departmentsview' => array (
  'name' => 'View Departments',
),
    'departmentscreate' => array (
  'name' => 'Create New Departments',
),
    'departmentsedit' => array (
  'name' => 'Edit Departments',
),
    'departmentsdelete' => array (
  'name' => 'Delete Departments',
),
    'locations' => [
        'name' => 'Standorte',
        'note' => 'Gewährt Zugriff auf den Bereich "Standorte" in der Anwendung.',
    ],
    'locationsview' => array (
  'name' => 'View Locations',
),
    'locationscreate' => array (
  'name' => 'Create New Locations',
),
    'locationsedit' => array (
  'name' => 'Edit Locations',
),
    'locationsdelete' => array (
  'name' => 'Delete Locations',
),
    'status-labels' => [
        'name' => 'Statusbezeichnungen',
        'note' => 'Gewährt Zugriff auf den Bereich "Statusbezeichnungen", die für Assets benutzt werden.',
    ],
    'statuslabelsview' => array (
  'name' => 'View Status Labels',
),
    'statuslabelscreate' => array (
  'name' => 'Create New Status Labels',
),
    'statuslabelsedit' => array (
  'name' => 'Edit Status Labels',
),
    'statuslabelsdelete' => array (
  'name' => 'Delete Status Labels',
),
    'custom-fields' => [
        'name' => 'Benutzerdefinierte Felder',
        'note' => 'Gewährt Zugriff auf den Abschnitt Benutzerdefinierte Felder der Anwendung, die von Assets verwendet wird.',
    ],
    'customfieldsview' => array (
  'name' => 'View Custom Fields',
),
    'customfieldscreate' => array (
  'name' => 'Create New Custom Fields',
),
    'customfieldsedit' => array (
  'name' => 'Edit Custom Fields',
),
    'customfieldsdelete' => array (
  'name' => 'Delete Custom Fields',
),
    'suppliers' => [
        'name' => 'Lieferanten',
        'note' => 'Gewährt Zugriff auf den Abschnitt Lieferanten der Anwendung.',
    ],
    'suppliersview' => array (
  'name' => 'View Suppliers',
),
    'supplierscreate' => array (
  'name' => 'Create New Suppliers',
),
    'suppliersedit' => array (
  'name' => 'Edit Suppliers',
),
    'suppliersdelete' => array (
  'name' => 'Delete Suppliers',
),
    'manufacturers' => [
        'name' => 'Hersteller',
        'note' => 'Gewährt Zugriff auf den Abschnitt Hersteller der Anwendung.',
    ],
    'manufacturersview' => array (
  'name' => 'View Manufacturers',
),
    'manufacturerscreate' => array (
  'name' => 'Create New Manufacturers',
),
    'manufacturersedit' => array (
  'name' => 'Edit Manufacturers',
),
    'manufacturersdelete' => array (
  'name' => 'Delete Manufacturers',
),
    'companies' => [
        'name' => 'Firmen',
        'note' => 'Gewährt Zugriff auf den Bereich Firmen der Anwendung.',
    ],
    'companiesview' => array (
  'name' => 'View Companies',
),
    'companiescreate' => array (
  'name' => 'Create New Companies',
),
    'companiesedit' => array (
  'name' => 'Edit Companies',
),
    'companiesdelete' => array (
  'name' => 'Delete Companies',
),
    'user-self-accounts' => [
        'name' => 'Benutzerkonten',
        'note' => 'Erlaubt Nicht-Administratoren die Möglichkeit, bestimmte Aspekte ihrer eigenen Benutzerkonten zu verwalten.',
    ],
    'selftwo-factor' => [
        'name' => 'Zwei-Faktor-Authentifizierung verwalten',
        'note' => 'Erlaubt Benutzern die Zwei-Faktor-Authentifizierung für ihre eigenen Konten zu aktivieren, zu deaktivieren und zu verwalten.',
    ],
    'selfapi' => [
        'name' => 'API-Token verwalten',
        'note' => 'Ermöglicht Benutzern, eigene API-Token zu erstellen, anzuschauen und zu widerrufen. Benutzer-Token haben die gleichen Berechtigungen wie der Benutzer, der sie erstellt hat.',
    ],
    'selfedit-location' => [
        'name' => 'Standort Aktualisieren',
        'note' => 'Ermöglicht Benutzern den Standort zu bearbeiten, der mit ihrem eigenen Benutzerkonto verknüpft ist.',
    ],
    'selfcheckout-assets' => [
        'name' => 'Assets Selbst Auschecken',
        'note' => 'Erlaubt es Benutzern Assets ohne Admin-Intervention selbst auszuchecken.',
    ],
    'selfview-purchase-cost' => [
        'name' => 'Einkaufspreis Anzeigen',
        'note' => 'Ermöglicht den Benutzern, den Einkaufspreis von Artikeln in ihrer Account-Ansicht anzuzeigen.',
    ],

    'depreciations' => [
        'name' => 'Abschreibungs-Management',
        'note' => 'Ermöglicht Benutzern das Verwalten und Anzeigen von Vermögensabschreibungsdaten.',
    ],
    'depreciationsview' => array (
  'name' => 'View Depreciation Details',
),
    'depreciationsedit' => array (
  'name' => 'Edit Depreciation Settings',
),
    'depreciationsdelete' => array (
  'name' => 'Delete Depreciation Records',
),
    'depreciationscreate' => array (
  'name' => 'Create Depreciation Records',
),

    'grant_all' => 'Erteile alle Berechtigungen für :area',
    'deny_all' => 'Verweigere alle Berechtigungen für :area',
    'inherit_all' => 'Alle Berechtigungen für :area von Berechtigungsgruppen vererben',
    'grant' => 'Erteile Berechtigungen für :area',
    'deny' => 'Verweigere Berechtigungen für :area',
    'inherit' => 'Alle Berechtigungen für :area von Berechtigungsgruppen vererben',
    'use_groups' => 'Wir empfehlen dringend, Berechtigungsgruppen zu verwenden, anstatt individuelle Berechtigungen für eine einfachere Verwaltung zuzuweisen.',

    'predefinedfilters' => array (
  'name' => 'Vordefinierte Filter',
  'note' => 'Gewährt Zugriff auf Vordefinierte Filter in der App.',
),
    'predefinedfiltercreate' => array (
  'name' => 'Öffentliche vordefinierte Filter erstellen',
),
    'predefinedfilterview' => array (
  'name' => 'Öffentliche vordefinierte Filter anzeigen',
),
    'predefinedfilteredit' => array (
  'name' => 'Öffentliche vordefinierte Filter bearbeiten',
),
    'predefinedfilterdelete' => array (
  'name' => 'Öffentliche vordefinierte Filter löschen',
),
];
