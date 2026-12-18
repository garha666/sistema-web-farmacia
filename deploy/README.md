# Piloto en EC2

Cada PR a `main` ejecuta PHPUnit y levanta una base desechable para probar las imágenes. Tras integrar, GitHub repite ambas pruebas sobre el commit de `main`. Un proceso en EC2 consulta la API pública de GitHub y solo instala ese commit si su ejecución de `push` terminó con éxito.

## Activación en el servidor

1. Verifica el nombre del proyecto con `docker compose ls`, los volúmenes y el origen HTTP. Respalda la base (por ejemplo con una instantánea manual de RDS) y los archivos privados antes de migrar. Si los archivos privados aún no tienen volumen, cópialos antes de reemplazar el contenedor. Mantén la misma `APP_KEY` y el mismo nombre de proyecto. Protege `main` y revisa todo cambio que pueda ejecutar Docker.
2. Instala Docker Compose v2, Bash, Git, curl, jq y flock. Crea `/etc/farmacia`, `/opt/farmacia-cd` y `/var/lib/farmacia-cd` con permisos `700`. Instala una copia revisada de `deploy/pull.sh` en `/opt/farmacia-cd/pull.sh` con permisos `700`. No instales un runner público en EC2.
3. Guarda las variables de producción en `/etc/farmacia/rds.env` (o `/etc/farmacia/pilot.env` para PostgreSQL local), legible solo por root. Para PostgreSQL local usa `.env.deploy.example` como referencia. Para RDS emplea `compose.rds.yaml`, el DNS privado y una ruta absoluta a la CA oficial. Nginx requiere un punto de entrada HTTPS externo.
4. Crea `/etc/farmacia/cd.env` con permisos `600`:

   ```sh
   PILOT_DIR=/var/lib/farmacia-cd
   PILOT_PROJECT=farmacia-rds
   PILOT_ENV=/etc/farmacia/rds.env
   PILOT_COMPOSE=compose.rds.yaml
   PILOT_ORIGIN=http://127.0.0.1:8081
   ```

5. Crea `/etc/systemd/system/farmacia-cd.service`:

   ```ini
   [Unit]
   Description=Desplegar Farmacia desde main tras CI exitoso
   Wants=network-online.target docker.service
   After=network-online.target docker.service

   [Service]
   Type=oneshot
   EnvironmentFile=/etc/farmacia/cd.env
   ExecStart=/opt/farmacia-cd/pull.sh
   TimeoutStartSec=900
   StandardOutput=journal
   StandardError=journal
   ```

6. Crea `/etc/systemd/system/farmacia-cd.timer`:

   ```ini
   [Unit]
   Description=Revisar main de Farmacia cada 5 minutos

   [Timer]
   OnBootSec=2min
   OnUnitActiveSec=5min
   AccuracySec=15s
   RandomizedDelaySec=20s

   [Install]
   WantedBy=timers.target
   ```

7. Ejecuta `systemctl daemon-reload`, `systemctl start farmacia-cd.service` y revisa `journalctl -u farmacia-cd.service`. Confirma el SHA en `/var/lib/farmacia-cd/deployed`, el acceso HTTPS y los saldos. Después habilita el ciclo automático con `systemctl enable --now farmacia-cd.timer` y compruébalo con `systemctl list-timers farmacia-cd.timer`.

Si falla la comprobación, detén el temporizador (`systemctl stop farmacia-cd.timer`) y revisa los logs antes de reintentar. Una migración puede haberse aplicado aunque el SHA no se haya registrado. Conserva la versión anterior y su configuración para recuperar el servicio. Revisa el espacio en disco y retira solo versiones que ya no usen los contenedores. No elimines los volúmenes.
