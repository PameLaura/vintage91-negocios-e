# Vintage 91

Tienda web de Vintage 91 desarrollada con Drupal, Drupal Commerce, MariaDB, n8n y Caddy. El proyecto se ejecuta con Docker Compose.

## Contenido

- `web/modules/custom` contiene los módulos propios de Drupal.
- `web/themes/custom` contiene el tema del sitio.
- `automation` contiene archivos de automatización presentes en el servidor.
- `deploy` contiene los archivos de despliegue.
- `config` contiene la configuración exportada disponible en el servidor.

## Configuración

La plantilla `.env.example` enumera las variables utilizadas. Crea un archivo privado `.env` en la raíz, sin subirlo al repositorio. Las credenciales de producción y las llaves privadas no se incluyen.

Con Docker y Docker Compose instalados, desde la raíz del proyecto:

```sh
docker compose --env-file .env -f deploy/compose.yaml --profile public up -d
docker compose --env-file .env -f deploy/compose.yaml --profile public ps
```

Una copia del código no incluye por sí sola los datos de la tienda. Restaurar la instalación existente requiere respaldos seguros y compatibles de la base de datos, los archivos subidos de Drupal y los datos de n8n, incluida su clave de cifrado. Estos respaldos no deben publicarse.

Los flujos que existen únicamente en la base de datos de n8n no están incluidos salvo que se exporten de forma segura. El envío de correos y las integraciones externas requieren configuración y pruebas independientes.
