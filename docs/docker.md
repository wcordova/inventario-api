# 🚀 Guía rápida: Levantar este proyecto Laravel con Docker (Windows)

Esta guía es **exclusiva** para levantar este proyecto usando Docker en Windows y conectarlo a una base de datos PostgreSQL local.

---

## 1. Requisitos previos

- Tener instalado [Docker Desktop](https://www.docker.com/products/docker-desktop/) en Windows.
- Tener una base de datos PostgreSQL corriendo en tu máquina local (no en Docker).
- Tener el archivo `.env` configurado en la raíz del proyecto.
- Haber construido la imagen Docker del proyecto:
  ```sh
  docker build -t inventory-api .
  ```

---

## 2. Configuración del archivo `.env`

Asegúrate de que las variables de conexión a la base de datos sean:

```
DB_CONNECTION=pgsql
DB_HOST=host.docker.internal
DB_PORT=5432
DB_DATABASE=nombre_de_tu_base
DB_USERNAME=tu_usuario
DB_PASSWORD=tu_password
```

- Cambia `nombre_de_tu_base`, `tu_usuario` y `tu_password` por los datos reales de tu PostgreSQL local.
- `host.docker.internal` permite que el contenedor acceda a tu base de datos local en Windows.

---

## 3. Ejecutar el contenedor

Si ya existe un contenedor con el mismo nombre, elimínalo primero:

```sh
docker stop laravel-api
docker rm laravel-api
```

Luego ejecuta el contenedor, cambia por tus datos, el ejemplo es:

```sh
docker run -d --name laravel-api -p 8080:80 -v "C:\Users\wcord\Documents\Desarrollo Creativo\inventario\api\.env:/var/www/html/.env" inventory-api
```

- Cambia la ruta del volumen si tu proyecto está en otra carpeta.
- El puerto 8080 es el que usarás en tu navegador.

---

## 4. Acceder a la aplicación

Abre tu navegador y visita:

```
http://localhost:8080
```

---

## 5. Comandos útiles dentro del contenedor

Para correr migraciones o cualquier comando de Artisan:

```sh
docker exec -it laravel-api php artisan migrate
```

Para ver logs de Laravel:

```sh
docker exec -it laravel-api tail -f storage/logs/laravel.log
```

---

## 6. Solución de problemas comunes

- **Error de conexión a la base de datos:**
  - Verifica que tu PostgreSQL local acepte conexiones externas (`listen_addresses = '*'` en `postgresql.conf`).
  - Usa `host.docker.internal` como `DB_HOST`.
  - Asegúrate de que el usuario, contraseña y base de datos existen y son correctos.
  - El puerto 5432 debe estar abierto en el firewall.

- **El contenedor ya existe:**
  - Elimínalo con `docker rm laravel-api` antes de crear uno nuevo.

- **Permisos de archivos:**
  - Si tienes problemas de permisos, puedes dar permisos a la carpeta `storage` y `bootstrap/cache` dentro del contenedor:
    ```sh
    docker exec -it laravel-api chown -R www-data:www-data storage bootstrap/cache
    ```


