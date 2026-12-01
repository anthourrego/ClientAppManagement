# ClientAppManagement

Panel en Laravel 13, React, Inertia y PHP 8.3 para administrar clientes y aplicativos. No publicar esta versión sin validar las integraciones y las medidas de seguridad del entorno.

## Funcionalidades

- **Clientes:** búsqueda, creación, edición de nombre, estado y ruta de imagen, y eliminación cuando no existan registros relacionados. El NIT se conserva al editar, como en GestionClientes.
- **Aplicativos y módulos:** creación, edición de nombre y estado y eliminación cuando no existan referencias. Cada módulo pertenece a un aplicativo; se puede cambiar de aplicativo solo si no tiene accesos asignados.
- **Asignaciones:** asociar un aplicativo a un cliente activo, editar su estado, licencias y datos de conexión, y habilitar o deshabilitar módulos del mismo aplicativo. No se pueden eliminar asignaciones con accesos o usuarios asociados. El cliente y el aplicativo de una asignación existente no se modifican.
- **Ingresos:** cada asignación muestra la cantidad de sesiones activas y permite abrir su página de ingresos para consultar las sesiones y el historial del cliente y aplicativo. La búsqueda por usuario (nombre o identificador) o IP se combina con los filtros de estado y fechas. Los filtros permiten seleccionar sesiones activas, cierres de sesión, cierres incorrectos o el historial completo, y rangos de fechas de inicio o cierre (con ambos extremos). Se considera activa una sesión con estado `A` y sin fecha de finalización; `F` indica un cierre de sesión y `M`, un cierre incorrecto. Los datos se consultan al abrir la página o cambiar la búsqueda, los filtros o la página.
- **Usuarios del panel:** crear, editar, activar, desactivar y eliminar usuarios de `users`. No se permite eliminar el usuario de la sesión ni desactivar el último usuario activo. Todos los usuarios activos tienen acceso de administrador.
- **Reportes:** diez aplicativos más asignados y diez clientes con más aplicativos, con sus totales y asignaciones activas.
- **Importar datos:** valida una conexión SQL Server y copia manualmente las siete tablas de negocio. Todos los usuarios activos tienen acceso.

La prueba de conexión a bases de clientes está pospuesta. No existe un catálogo independiente de bases de datos en el esquema actual: los datos de conexión se administran dentro de cada asignación.

Por compatibilidad, la contraseña de conexión se guarda en el campo existente `Clave` sin cifrado adicional y `ClaveAPI` se guarda como MD5, igual que GestionClientes. Las claves guardadas no se muestran; dejar sus campos vacíos al editar conserva los valores anteriores. No se pueden borrar desde el panel. Este formato heredado no proporciona protección adecuada para credenciales: restrinja el acceso a la base, use TLS confiable y evalúe una migración coordinada con todos los consumidores antes de usarlo en producción.

## Base de datos

La migración inicial reproduce las tablas de negocio de `GESTION_CONF_PROSOF`, sus claves e índices. Laravel administra su historial en la tabla estándar `migrations`. No copia datos ni crea procedimientos o funciones de SQL Server. La migración no añade claves foráneas ni reglas que no existan en el esquema original. Una segunda migración crea la tabla histórica `Segur`; una migración posterior elimina la función histórica `EdadDecimal` si existe.

El panel permite importar desde otra base SQL Server con la misma estructura y collation. Requiere acceso de solo lectura al origen y permisos de lectura e inserción en el destino; para `IDENTITY_INSERT`, la cuenta debe ser propietaria de las tablas o tener permiso `ALTER` sobre ellas. Primero comprueba las columnas y cuenta los registros. También detecta NIT repetidos en los clientes del origen y, por separado, coincidencias entre origen y destino por identificador o NIT. Los NIT nulos repetidos se consideran conflictos. Las coincidencias de NIT impiden la importación; se muestran hasta 100 resultados en cada revisión. No detecta todos los conflictos en otras tablas. Durante la importación bloquea las tablas de origen y destino, vuelve a comprobar los NIT del origen, reasigna los identificadores ocupados y actualiza las referencias internas de clientes y asignaciones. Los identificadores disponibles y `Ingreso.intUsuarioId` (externo) se conservan. Se cancela la transacción completa ante NIT duplicados, referencias de origen inexistentes, relaciones incompatibles u otros errores. Si falla la inserción de un cliente, informa su identificador y el tipo de error conocido; puede requerirse revisar las restricciones del destino. Los aplicativos y módulos existentes se conservan; si un módulo existente pertenece a otro aplicativo, se cancela. No importa cuentas del panel ni tablas internas de Laravel.

Haga un respaldo y programe una ventana sin escrituras antes de importar. Una repetición puede detenerse por registros ya existentes; no es una sincronización. Use HTTPS y un certificado SQL Server confiable, y configure `DB_TRUST_SERVER_CERTIFICATE=0` para verificarlo. La contraseña ingresada para el origen no se almacena; los campos sensibles que forman parte de los datos heredados se copian tal como están. Si se interrumpe la conexión del navegador, verifique el destino antes de reintentar: la operación podría haber terminado sin que llegara la respuesta. La importación establece el límite de ejecución de PHP en 300 segundos; el servidor web o proxy también debe permitir una espera suficiente. En sistemas Unix, ese límite de PHP no incluye necesariamente el tiempo de las consultas a la base de datos.

Las migraciones posteriores crean `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches` y `failed_jobs`. La tabla activa del panel es `users`, con `username`, `password`, `is_actived` (booleano) y `last_login_at`. No incluye correo; la tabla de tokens por sí sola no habilita la recuperación de contraseñas. La cola configurada con `QUEUE_CONNECTION=database` también necesita un worker en ejecución para procesar los trabajos.

La migración de cuentas copia desde `Segur` en la misma base, preservando identificadores, hashes, estado y fechas. Exige que `users` esté vacía y no elimina ni sincroniza `Segur` después de la copia. Otra migración convierte los nombres de las columnas de `users` y los estados `A`/`I` a `true`/`false`; rechaza cualquier otro estado sin modificar la tabla. La tabla histórica conserva hashes y debe protegerse; cualquier cambio posterior en ella no afecta al panel. Antes de actualizar una instalación existente, verifique el historial y haga un respaldo, detenga el panel y cualquier escritura de usuarios, y ejecute las migraciones pendientes antes de iniciar la nueva versión. Verifique las cuentas y el acceso antes de reanudar el servicio. No se copian cuentas de una base externa.

La migración inicial es exclusivamente para **una base SQL Server nueva y vacía**, con collation `Modern_Spanish_CI_AS`. La cuenta necesita `VIEW DEFINITION` y permisos para crear los objetos. El código rechaza bases con otros objetos de usuario, pero Laravel puede crear primero la tabla `migrations`: **no ejecute `artisan migrate` sobre una base existente sin un historial verificado**. Si las tablas estándar ya existen sin sus migraciones registradas, revise el esquema y el historial antes de migrar; no se omiten ni se sustituyen automáticamente.

Las migraciones inicial, de copia de cuentas y de conversión de columnas no admiten rollback automático para proteger los datos. Las migraciones de creación de tablas sí eliminan sus tablas y datos al revertirse. No use `migrate:rollback`, `migrate:fresh` ni `migrate:reset` en una base con datos sin verificar el alcance y contar con respaldo.

## Configuración

1. Instale las dependencias con `composer install` y copie `.env.example` a `.env`.
2. Configure la conexión SQL Server y, si `APP_KEY` está vacía, genere la clave con `php artisan key:generate`. No regenere una clave existente ni almacene credenciales en el repositorio. Configure `SESSION_DRIVER=file`, `CACHE_STORE=file` y permisos de escritura para `storage`.
3. Solo para una base nueva y vacía autorizada, ejecute `php artisan migrate`.
4. Ejecute `php artisan panel:create-user` en una terminal segura. El comando pide la contraseña sin mostrarla y no acepta credenciales como argumentos. Todos los usuarios activos del panel tienen acceso de administrador; aún no existen roles diferenciados.
5. Ejecute `npm install` y `npm run build` para compilar la interfaz.

La conexión SQL Server cifra el tráfico por defecto, pero confía en el certificado sin verificar la identidad del servidor. Para validar el certificado, configure `DB_TRUST_SERVER_CERTIFICATE=0` y utilice un certificado confiable.

El panel acepta contraseñas compatibles con `password_verify`, como las creadas por GestionClientes. Solo permite usuarios activos y cierra su sesión si se desactivan o cambia su contraseña. El comando de creación exige contraseñas nuevas de al menos 12 caracteres.

## Validación de despliegue en WampServer

Antes de publicar, seleccione PHP 8.3 u 8.x en WampServer y habilite sus extensiones requeridas. Para SQL Server, `pdo_sqlsrv` debe estar habilitada tanto en PHP de consola como en PHP de Apache. Configure `.env` con `APP_ENV=production`, `APP_DEBUG=false`, una `APP_KEY` existente, `APP_URL` HTTPS y la conexión autorizada. No cambie ni regenere la clave de una instalación existente.

Si es una instalación nueva, copie `.env.example` a `.env` sin sobrescribir una configuración existente. Instale las dependencias y compile el frontend:

```powershell
composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
composer check-platform-reqs --no-dev
```

Ejecute el preflight usando el `php.exe` de la misma versión seleccionada en WampServer:

```powershell
& 'C:\wamp64\bin\php\php8.3.x\php.exe' artisan panel:check-deployment
```

Reemplace `php8.3.x` por la carpeta instalada. El comando verifica PHP y extensiones, configuración de producción, URL HTTPS, recursos compilados, permisos observables desde PHP CLI y una consulta de solo lectura a la base. No ejecuta migraciones ni escribe datos. Un resultado correcto desde CLI no garantiza que Apache use la misma versión de PHP ni que su cuenta de servicio tenga los mismos permisos.

En Apache, configure `DocumentRoot` para apuntar exclusivamente a la carpeta `public`, habilite `mod_rewrite` y permita las reglas `.htaccess` para esa carpeta. No publique la raíz del proyecto. Confirme desde WampServer que PHP de Apache tiene habilitados los mismos módulos de base de datos y otorgue a la cuenta del servicio escritura en `storage` y `bootstrap/cache`. Finalmente, pruebe `/up` y `/login` desde el navegador por la URL HTTPS definitiva.

El preflight no valida la configuración de Apache ni la estructura de la base. La migración de negocio inicial solo aplica a una base SQL Server nueva y vacía, con collation `Modern_Spanish_CI_AS`; antes de migrar una instalación existente, verifique su historial y respaldo como se indica arriba. No ejecute `migrate:fresh`, `migrate:rollback` ni `migrate:reset` para esta validación.

## Datos iniciales

Tras crear el esquema en una base autorizada, `php artisan db:seed` carga los 15 aplicativos y 23 módulos del catálogo de GestionClientes. Los aplicativos se crean primero; cada módulo conserva su aplicativo. El proceso solo inserta códigos faltantes y no modifica los nombres ni estados existentes. Si un módulo existente pertenece a otro aplicativo, se cancela toda la carga para que el conflicto se revise manualmente. No ejecute los seeders en la base principal sin autorización y respaldo.

También se pueden ejecutar `php artisan db:seed --class=AplicativoSeeder` y `php artisan db:seed --class=ModuloSeeder` por separado; el segundo requiere que ya existan los aplicativos correspondientes. `php artisan db:seed --class=ReporteSeeder` muestra los aplicativos, módulos y usuarios del panel sin modificar datos ni mostrar contraseñas; su salida contiene nombres de usuario.

Por seguridad, no se migraron la contraseña predeterminada ni el seeder que elimina todos los usuarios. Cree el administrador de forma interactiva con `php artisan panel:create-user`. Los seeders de catálogos no crean ni modifican usuarios.

`composer run setup` no ejecuta migraciones. Para producción se requiere HTTPS con certificado confiable, cookies seguras y protección de `.env`, sesiones, logs y base de datos. Configure `DB_TRUST_SERVER_CERTIFICATE=0` para validar el certificado de SQL Server; no exponga esta versión incompleta.
