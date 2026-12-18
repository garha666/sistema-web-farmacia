# Piloto en EC2

Cada PR a `main` ejecuta PHPUnit y levanta una base desechable para probar las imágenes. Tras integrar, GitHub repite ambas pruebas sobre el commit de `main`. Un proceso en EC2 consulta la API pública de GitHub y solo instala ese commit si su ejecución de `push` terminó con éxito.

## Activación en el servidor

1. Verifica el nombre del proyecto con `docker compose ls`, los volúmenes y el origen HTTP. Respalda la base y los archivos privados antes de migrar. Si los archivos privados aún no tienen volumen, cópialos antes de reemplazar el contenedor. Mantén la misma `APP_KEY` y el mismo nombre de proyecto. Protege `main` y revisa todo cambio que pueda ejecutar Docker.
2. Usa una cuenta de despliegue con Docker Compose v2, Bash, Git, curl, jq y flock. Crea `/var/lib/farmacia-cd` con permisos 700 para esa cuenta. Instala una copia revisada de `deploy/pull.sh` en `/opt/farmacia/pull.sh`. No instales un runner público en EC2.
3. Guarda las variables de producción en `/etc/farmacia/pilot.env`, legible solo por la cuenta de despliegue. Para PostgreSQL local usa `.env.deploy.example` como referencia. Para RDS emplea `compose.rds.yaml`, el DNS privado y una ruta absoluta a la CA oficial. Nginx requiere un punto de entrada HTTPS externo.
4. Crea `/etc/farmacia/cd.env` con estos valores de ejemplo, ajustados al servicio existente:

```sh
PILOT_DIR=/var/lib/farmacia-cd
PILOT_PROJECT=farmacia
PILOT_ENV=/etc/farmacia/pilot.env
PILOT_COMPOSE=compose.yaml
PILOT_ORIGIN=http://127.0.0.1:8080
```

5. Ejecuta `bash -c 'source /etc/farmacia/cd.env && source /opt/farmacia/pull.sh'` como la cuenta de despliegue. Confirma el SHA en `deployed`, el acceso por HTTPS y los saldos. Después agrega esta línea al crontab de la misma cuenta:

```cron
*/5 * * * * bash -c 'source /etc/farmacia/cd.env && source /opt/farmacia/pull.sh'
```

Si falla la comprobación, pausa cron y revisa los logs antes de reintentar. Una migración puede haberse aplicado aunque el SHA no se haya registrado. Conserva la versión anterior y su configuración para recuperar el servicio. Revisa el espacio en disco y retira solo versiones que ya no usen los contenedores. No elimines los volúmenes.
