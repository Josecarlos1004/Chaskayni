# Guía de despliegue de Chaskayni en Railway

## Preparar la aplicación

1. En Railway, abre el servicio web de Chaskayni y confirma que el directorio raíz sea la raíz del repositorio, donde están `Dockerfile` y `composer.json`.
2. En **Build**, selecciona Dockerfile o define `RAILWAY_DOCKERFILE_PATH=Dockerfile`. En los registros del build debe aparecer `Using detected Dockerfile!`.
3. En **Deploy**, borra cualquier Start Command personalizado para que se use el `CMD` del Dockerfile. El contenedor ejecuta `docker/iniciar.sh`, que configura Apache con `$PORT`, prepara el enlace de almacenamiento y ejecuta las migraciones normales (`php artisan migrate --force`).
4. Conserva la base MySQL de Railway y sus variables. En la aplicación, usa las referencias de Railway para `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`; no copies credenciales a este repositorio.
5. Define `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` y `APP_URL` con los valores de Railway. Usa la URL pública con `https://` en `APP_URL`. `bootstrap/app.php` confía en los proxies de Railway en producción para respetar `X-Forwarded-Proto` y generar formularios y enlaces HTTPS; en local mantiene la confianza limitada a loopback. Puedes sobrescribir los proxies confiables con `TRUSTED_PROXIES`. Mantén la misma `APP_KEY` entre despliegues: se usa para cifrar datos personales.
6. Para correo real, configura un proveedor SMTP y sus variables `MAIL_*`. La configuración de ejemplo usa el registro local y no envía correo.

## Imágenes y archivos

El volumen `mysql-volume` conserva la base de datos, no las imágenes subidas por Laravel. Como la demostración dura tres días y no se desea pagar por almacenamiento persistente, no crees ni adjuntes un volumen para las imágenes.

Después del último despliegue, se pueden copiar los archivos existentes al almacenamiento temporal de la instancia activa con Railway CLI:

    railway service files upload .\storage\app\public /var/www/html/storage/app/public --service Chaskayni --environment production --project <PROJECT_ID>
    railway service files upload .\storage\app\private /var/www/html/storage/app/private --service Chaskayni --environment production --project <PROJECT_ID>

El proyecto conserva `FILESYSTEM_PUBLIC_DRIVER=local` y `FILESYSTEM_PRIVATE_DRIVER=local`. XAMPP sigue usando `storage/app` local. Los archivos de la instancia Railway son temporales: estarán disponibles en el despliegue activo, pero pueden desaparecer al redesplegar o reemplazar el contenedor. Para la prueba, carga los archivos después del último despliegue y no publiques cambios que disparen otro mientras dure la demostración.

Las fotos locales revisadas ocupan aproximadamente 2.4 MB. El almacenamiento efímero forma parte de los límites de uso del plan; revisa los créditos y el consumo del servicio. Railway permite cargar archivos de servicio mediante su [CLI oficial](https://docs.railway.com/cli/service). Si más adelante se necesita persistencia, la aplicación también reconoce `RAILWAY_VOLUME_MOUNT_PATH`, pero un volumen tiene costo de almacenamiento según uso; no se crea automáticamente.
## Migraciones y datos personales

Antes de desplegar migraciones que transformen datos, crea una copia de seguridad de MySQL desde Railway. La nueva migración cifra los DNI ya guardados y agrega una huella HMAC para conservar la validación de unicidad. Debe ejecutarse una sola vez mediante `php artisan migrate`; nunca uses `migrate:fresh`. No cambies la `APP_KEY` después de cifrar los DNI: sin la clave con la que fueron cifrados no se podrán leer. `migrate:rollback` descifra el DNI para volver al esquema anterior, así que úsalo solo como parte de un rollback planificado. No subas `.env`, copias de seguridad ni credenciales a GitHub.

No ejecutes `db:seed` en producción: los seeders de demostración se bloquearon para ese entorno. Crea y aprueba las cuentas reales desde los flujos administrativos.

## Cómo reconocer el fallo anterior

Si los logs mencionan `ServeCommand.php` o `artisan serve`, Railway está iniciando el servidor de desarrollo de Laravel. El servicio debe construir la imagen del `Dockerfile` y arrancar Apache mediante `docker/iniciar.sh`; la advertencia de `PHP_CLI_SERVER_WORKERS` no es una corrección para el despliegue.