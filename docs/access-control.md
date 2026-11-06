# Control de acceso web

Los roles y permisos descritos aquí protegen las rutas web y las acciones Livewire. Las API, webhooks y tareas programadas conservan sus mecanismos de autenticación existentes.

## Permisos

Los identificadores siguen `leadsya.{recurso}.{acción}`, por ejemplo `leadsya.leads.crear`. El catálogo base vive en `config/access_control.php`; `AccessControlSeeder` crea el catálogo y los cuatro roles iniciales.

Los permisos del rol se preseleccionan al asignarlo a un usuario, pero se pueden agregar o retirar antes de guardar. Los permisos de usuario distinguen las concesiones heredadas, las asignaciones directas y las excepciones explícitas. Al modificar el rol, se propagan sus nuevas concesiones y retiros sin borrar las asignaciones directas ni las excepciones individuales. El seeder solo configura la plantilla de permisos cuando crea un rol por primera vez.

## Alcance de clientes

Cada usuario no superadministrador debe tener al menos un cliente asociado, y solo se le pueden asignar clientes dentro del alcance del administrador que lo gestiona. Los filtros de datos se aplican por módulo; no se debe asumir que asignar un cliente limita automáticamente todas las consultas del proyecto.

Trafficker y Cliente reciben permisos iniciales configurables. Ningún rol, incluido Cliente, tiene una restricción fija de módulos: el acceso web se determina por los permisos efectivos del usuario. Cada acción sigue requiriendo el permiso correspondiente en el servidor; las APIs y los procesos programados mantienen sus mecanismos propios.

## Cuentas y sesiones

Cinco contraseñas incorrectas bloquean la cuenta. Solo el restablecimiento de contraseña vuelve a habilitar `estado_logueo`. `estado_suscripcion` controla el acceso de forma independiente; al desactivarla, se invalida el token de recordar sesión, se eliminan las sesiones del driver de base de datos y se incrementa la versión de sesión para cerrar también las sesiones de otros drivers. El middleware vuelve a comprobar estos estados en cada petición web, también en las actualizaciones Livewire.

## Bootstrap

1. Aplicar la migración aditiva `2026_11_04_000000_create_access_control_tables` en MySQL.
2. Confirmar que existan las cuentas `sebastian.ayala@leadsya.com` y `edwin.hernandez@leadsya.com`.
3. Ejecutar `php artisan db:seed --class=AccessControlSeeder` para crear roles/permisos y asignar el rol de Superadministrador a las cuentas identificadas.

`DatabaseSeeder` también llama al seeder de acceso después de crear sus datos de demostración. No ejecutar `migrate:fresh` en bases con datos existentes.

## Seguridad administrativa

Los Administradores pueden gestionar usuarios, roles y permisos dentro del alcance de clientes que ellos mismos administran. No pueden asignar permisos que no poseen, ni promover cuentas a Superadministrador. El código impide eliminar, degradar o desactivar al último Superadministrador activo.
