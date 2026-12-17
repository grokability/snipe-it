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
        'name' => 'Súper Usuario',
        'note' => 'Determines whether the user has full access to all aspects of the admin. This setting overrides ALL more specific and restrictive permissions throughout the system. ',
    ],
    'admin' => [
        'name' => 'Acceso de administrador',
        'note' => 'Determines whether the user has access to most aspects of the system EXCEPT the System Admin Settings. These users will be able to manage users, locations, categories, etc, but ARE constrained by Full Multiple Company Support if it is enabled.',
    ],

    'import' => [
        'name' => 'Importar CSV',
        'note' => 'Esto permitirá a los usuarios importar aunque se niegue el acceso a usuarios, activos, etc en otros lugares.',
    ],

    'reports' => [
        'name' => 'Acceso a Informes',
        'note' => 'Determines whether the user has access to the Reports section of the application.',
    ],

    'assets' => [
        'name' => 'Activos',
        'note' => 'Otorga acceso a la sección Activos de la aplicación. ',
    ],

    'assetsview' => [
        'name' => 'Ver activos',
        'note' => 'Note that users with this permission will also be able to see (not modify or delete) files uploaded to the asset model as well. This is to make it easier to share common documents like user manuals across assets without having to upload them to every asset, and to avoid having to grant the user permission to modify asset files. Users with this permission will also be able to view edit and checkin history.',
    ],

    'assetscreate' => [
        'name' => 'Crear nuevos activos',
    ],

    'assetsedit' => [
        'name' => 'Editar activos',
    ],

    'assetsdelete' => [
        'name' => 'Eliminar activos',
    ],

    'assetscheckin' => [
        'name' => 'Devolver',
        'note' => 'Check assets back into inventory that are currently checked out. If the asset has license seats attached, those seats are released back to the free pool as part of the check-in, even if the user does not have the Check In license permission.',
    ],

    'assetscheckout' => [
        'name' => 'Entregar',
        'note' => 'Assign assets in inventory by checking them out. If the asset has license seats attached, those seats follow the asset to the new assignee, even if the user does not have the Check Out license permission.',
    ],

    'assetsaudit' => [
        'name' => 'Auditar activos',
        'note' => 'Permite al usuario marcar un activo como inventoriado físicamente.',
    ],

    'assetsviewrequestable' => [
        'name' => 'View Requestable Items',
        'note' => 'Allows the user to view items that are marked as requestable.',
    ],

    'assetsviewencrypted-custom-fields' => [
        'name' => 'Ver Campos Personalizados Encriptados',
        'note' => 'Allows the user to view and modify encrypted custom fields on assets.',
    ],

    'accessories' => [
        'name' => 'Accesorios',
        'note' => 'Otorga acceso a la sección Accesorios de la aplicación.',
    ],

    'accessoriesview' => [
        'name' => 'Ver Accesorios',
    ],
    'accessoriescreate' => [
        'name' => 'Crear nuevo Accesorio',
    ],
    'accessoriesedit' => [
        'name' => 'Editar Accesorios',
    ],
    'accessoriesdelete' => [
        'name' => 'Eliminar Accesorios',
    ],
    'accessoriescheckout' => [
        'name' => 'Entregar Accesorios',
        'note' => 'Asignar accesiorios en inventario al entregarlos.',
    ],
    'accessoriescheckin' => [
        'name' => 'Devolver accesorios.',
        'note' => 'Devolver accesorios que están entregados al inventario.',
    ],
    'accessoriesfiles' => [
        'name' => 'Administrar archivos de accesorios',
        'note' => 'Allows the user to upload, download, and delete files associated with accessories. (This only makes sense with view privileges or higher.)',
    ],

    'assetsfiles' => [
        'name' => 'Gestionar Archivos de Activos',
        'note' => 'Allows the user to upload, download, and delete files associated with assets. (This only makes sense with view privileges or higher.)',
    ],

    'usersfiles' => [
        'name' => 'Administrar archivos de usuario',
        'note' => 'Allows the user to upload, download, and delete files associated with users. (This only makes sense with view privileges or higher.)',
    ],

    'modelsfiles' => [
        'name' => 'Gestionar Archivos de Modelos',
        'note' => 'Allows the user to upload, download, and delete files associated with asset models on both the model view and the asset view screens. (This only makes sense with view privileges or higher.)',
    ],

    'departmentsfiles' => [
        'name' => 'Gestionar Ficheros del Departamento',
        'note' => 'Allows the user to upload, download, and delete files associated with departments. (This only makes sense with view privileges or higher.)',
    ],

    'suppliersfiles' => [
        'name' => 'Gestionar Ficheros del Proveedor',
        'note' => 'Allows the user to upload, download, and delete files associated with suppliers. (This only makes sense with view privileges or higher.)',
    ],

    'locationsfiles' => [
        'name' => 'Gestionar Archivos de Ubicaciones',
        'note' => 'Allows the user to upload, download, and delete files associated with locations.(This only makes sense with view privileges or higher.)',
    ],

    'companiesfiles' => [
        'name' => 'Gestionar Archivos de Empresa',
        'note' => 'Permite al usuario subir, descargar y eliminar archivos asociados con empresas. (Esto sólo tiene sentido con privilegios de visualización o superiores)',
    ],

    'consumablesfiles' => [
        'name' => 'Administrar archivos de Consumibles.',
        'note' => 'Allows the user to upload, download, and delete files associated with consumables. (This only makes sense with view privileges or higher.)',
    ],

    'consumables' => [
        'name' => 'Consumibles',
        'note' => 'Otorga acceso a la sección Consumibles de la aplicación.',
    ],
    'consumablesview' => [
        'name' => 'Ver consumibles',
    ],
    'consumablescreate' => [
        'name' => 'Crear nuevos consumibles',
    ],
    'consumablesedit' => [
        'name' => 'Editar consumibles',
    ],
    'consumablesdelete' => [
        'name' => 'Eliminar consumibles',
    ],
    'consumablescheckout' => [
        'name' => 'Entregar Consumibles',
        'note' => 'Asignar consumibles en inventario al entregarlos.',
    ],

    'licenses' => [
        'name' => 'Licencias',
        'note' => 'Otorga acceso a la sección Licencias de la aplicación.',
    ],
    'licensesview' => [
        'name' => 'Ver Licencias',
    ],
    'licensescreate' => [
        'name' => 'Crear nueva Licencia',
    ],
    'licensesedit' => [
        'name' => 'Editar Licencias',
    ],
    'licensesdelete' => [
        'name' => 'Eliminar Licencias',
    ],
    'licensescheckout' => [
        'name' => 'Asignar Licencias',
        'note' => 'Permite al usuario asignar licencias a activos o usuarios.',
    ],
    'licensescheckin' => [
        'name' => 'Desasignar Licencias',
        'note' => 'Permite al usuario desasignar licencias a activos o usuarios.',
    ],
    'licensesfiles' => [
        'name' => 'Administrar archivos de Licencias',
        'note' => 'Permite al usuario subir, descargar, y eliminar archivos asociados a licencias.',
    ],
    'componentsfiles' => [
        'name' => '',
        'note' => 'Allows the user to upload, download, and delete files associated with components.',
    ],

    'licenseskeys' => [
        'name' => 'Administrar claves de licencia',
        'note' => 'Permite al usuario ver las claves de producto asociadas a licencias.',
    ],
    'components' => [
        'name' => 'Componentes',
        'note' => 'Otorga acceso a la sección Componentes de la aplicación.',
    ],
    'componentsview' => [
        'name' => 'Ver Componentes',
    ],
    'componentscreate' => [
        'name' => 'Crear nuevos componentes',
    ],
    'componentsedit' => [
        'name' => 'Editar Componentes',
    ],
    'componentsdelete' => [
        'name' => 'Eliminar Componentes',
    ],

    'componentscheckout' => [
        'name' => 'Check Out Components',
        'note' => 'Assign components in inventory by checking them out.',
    ],
    'componentscheckin' => [
        'name' => 'Check In Components',
        'note' => 'Check components back into inventory that are currently checked out.',
    ],
    'kits' => [
        'name' => 'Kits predefinidos',
        'note' => 'Grants access to the Predefined Kits section of the application.',
    ],
    'kitsview' => [
        'name' => 'Ver Kits Predefinidos',
    ],
    'kitscreate' => [
        'name' => 'Crear Nuevos Kit Predefinidos',
    ],
    'kitsedit' => [
        'name' => 'Editar Kits Predefinidos',
    ],
    'kitsdelete' => [
        'name' => 'Eliminar Kits Predefinidos',
    ],
    'users' => [
        'name' => 'Usuarios',
        'note' => 'Grants access to the Users section of the application.',
    ],
    'usersview' => [
        'name' => 'Ver usuarios',
        'note' => 'Users with this permission will also be able to view edit and checkin history. Access to files uploaded to a user is gated separately by the Manage User Files permission.',
    ],
    'userscreate' => [
        'name' => 'Crear Nuevos Usuarios',
    ],
    'usersedit' => [
        'name' => 'Editar Usuarios',
    ],
    'usersdelete' => [
        'name' => 'Eliminar Usuarios',
    ],
    'models' => [
        'name' => 'Modelos',
        'note' => 'Dar acceso a la sección de Modelos de la aplicación.',
    ],
    'modelsview' => [
        'name' => 'Ver modelos',
    ],

    'modelscreate' => [
        'name' => 'Crear nuevos modelos',
    ],
    'modelsedit' => [
        'name' => 'Editar Modelos',
    ],
    'modelsdelete' => [
        'name' => 'Eliminar Modelos',
    ],
    'categories' => [
        'name' => 'Categorías',
        'note' => 'Dar acceso a la sección de Categorías de la aplicación.',
    ],
    'categoriesview' => [
        'name' => 'Ver categorias',
    ],
    'categoriescreate' => [
        'name' => 'Crer Nuevas Categorias',
    ],
    'categoriesedit' => [
        'name' => 'Editar Categorias',
    ],
    'categoriesdelete' => [
        'name' => 'Eliminar Categorias',
    ],
    'departments' => [
        'name' => 'Departamentos',
        'note' => 'Dar acceso a la sección de Departamentos de la aplicación.',
    ],
    'departmentsview' => [
        'name' => 'Ver Departamentos',
    ],
    'departmentscreate' => [
        'name' => 'Crear nuevos departamentos',
    ],
    'departmentsedit' => [
        'name' => 'Editar Departamentos',
    ],
    'departmentsdelete' => [
        'name' => 'Eliminar Departamentos',
    ],
    'locations' => [
        'name' => 'Ubicaciones',
        'note' => 'Grants access to the Locations section of the application.',
    ],
    'locationsview' => [
        'name' => 'Ver Ubicaciones',
    ],
    'locationscreate' => [
        'name' => 'Crear Nuevas Ubicaciones',
    ],
    'locationsedit' => [
        'name' => 'Editar Ubicaciones',
    ],
    'locationsdelete' => [
        'name' => 'Eliminar Ubicaciones',
    ],
    'status-labels' => [
        'name' => 'Etiquetas de estado',
        'note' => 'Grants access to the Status Labels section of the application used by Assets.',
    ],
    'statuslabelsview' => [
        'name' => 'View Status Labels',
    ],
    'statuslabelscreate' => [
        'name' => 'Create New Status Labels',
    ],
    'statuslabelsedit' => [
        'name' => 'Edit Status Labels',
    ],
    'statuslabelsdelete' => [
        'name' => 'Eliminar Etiquetas de Estado',
    ],
    'custom-fields' => [
        'name' => 'Campos personalizados',
        'note' => 'Dar acceso a la sección de Campos Personalizados de la aplicación utilizada por los Activos.',
    ],
    'customfieldsview' => [
        'name' => 'Ver Campos Personalizados',
    ],
    'customfieldscreate' => [
        'name' => 'Crear Nuevos Campos Personalizados',
    ],
    'customfieldsedit' => [
        'name' => 'Editar Campos Personalizados',
    ],
    'customfieldsdelete' => [
        'name' => 'Eliminar Campos Personalizados',
    ],
    'suppliers' => [
        'name' => 'Proveedores',
        'note' => 'Dar acceso a la sección de Proveedores  de la aplicación. ',
    ],
    'suppliersview' => [
        'name' => 'Ver proveedor',
    ],
    'supplierscreate' => [
        'name' => 'Crear nuevos proveedores',
    ],
    'suppliersedit' => [
        'name' => 'Editar Proveedores',
    ],
    'suppliersdelete' => [
        'name' => 'Eliminar Proveedores',
    ],
    'manufacturers' => [
        'name' => 'Fabricantes',
        'note' => 'Grants access to the Manufacturers section of the application.',
    ],
    'manufacturersview' => [
        'name' => 'Ver Fabricantes',
    ],
    'manufacturerscreate' => [
        'name' => 'Crear Nuevos Fabricantes',
    ],
    'manufacturersedit' => [
        'name' => 'Editar Fabricantes',
    ],
    'manufacturersdelete' => [
        'name' => 'Eliminar Fabricantes',
    ],
    'companies' => [
        'name' => 'Compañías',
        'note' => 'Grants access to the Companies section of the application.',
    ],
    'companiesview' => [
        'name' => 'Ver empresas',
    ],
    'companiescreate' => [
        'name' => 'Crear Nuevas Empresas',
    ],
    'companiesedit' => [
        'name' => 'Editar Empresas',
    ],
    'companiesdelete' => [
        'name' => 'Eliminar Empresas',
    ],
    'user-self-accounts' => [
        'name' => 'Cuentas propias del usuario',
        'note' => 'Grants non-admin users the ability to manage certain aspects of their own user accounts.',
    ],
    'selftwo-factor' => [
        'name' => 'Administrar Autenticación de dos Factores',
        'note' => 'Permite a los usuarios habilitar, desactivar y administrar la autenticación de dos factores para sus propias cuentas.',
    ],
    'selfapi' => [
        'name' => 'Administrar las claves del API',
        'note' => 'Permite a los usuarios crear, ver y revocar sus propios tokens API. Los tokens de usuario tendrán los mismos permisos que el usuario que los creo.',
    ],
    'selfedit-location' => [
        'name' => 'Editar Ubicación',
        'note' => 'Permite a los usuarios editar la ubicación asociada con su propia cuenta de usuario.',
    ],
    'selfcheckout-assets' => [
        'name' => 'Self Check Out Assets',
        'note' => 'Allows users to check out assets to themselves without admin intervention.',
    ],
    'selfview-purchase-cost' => [
        'name' => 'Ver Coste de Compra',
        'note' => 'Allows users to view the purchase cost of items in their account view.',
    ],

    'depreciations' => [
        'name' => 'Depreciation Management',
        'note' => 'Allows users to manage and view asset depreciation details.',
    ],
    'depreciationsview' => [
        'name' => 'View Depreciation Details',
    ],
    'depreciationsedit' => [
        'name' => 'Edit Depreciation Settings',
    ],
    'depreciationsdelete' => [
        'name' => 'Delete Depreciation Records',
    ],
    'depreciationscreate' => [
        'name' => 'Create Depreciation Records',
    ],

    'grant_all' => 'Permitir todos los permisos para :area',
    'deny_all' => 'Deny all permissions for :area',
    'inherit_all' => 'Heredar todos los permisos del :area de grupos de permisos',
    'grant' => 'Otorgar permiso para :area',
    'deny' => 'Denegar permiso para :area',
    'inherit' => 'Heredar permiso para :area de los grupos de permisos',
    'use_groups' => 'We strongly suggest using Permission Groups instead of assigning individual permissions for easier management.',

];
