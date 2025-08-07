### 1. Requisitos previos

- Tener instalado [Docker Desktop](https://www.docker.com/products/docker-desktop/) en Windows.
- Tener una base de datos PostgreSQL corriendo en tu máquina local (o saber cómo levantarla con Docker).
- Tener configurado el archivo `.env` en la raíz del proyecto.

---

### 2. Configuración de PostgreSQL local

Si tu base de datos está en tu máquina Windows:

1. **Permitir conexiones externas:**
   - Edita el archivo `postgresql.conf` y cambia:
     ```
     listen_addresses = '*'
     ```
   - Edita el archivo `pg_hba.conf` y agrega al final:
     ```
     host    all             all             0.0.0.0/0               md5
     ```
   - Reinicia el servicio de PostgreSQL como administrador:
     ```powershell
     net stop postgresql-x64-XX
     net start postgresql-x64-XX
     ```
     (Reemplaza `XX` por tu versión real, por ejemplo, `15`, `14`, etc.)

2. **Asegúrate de que el puerto 5432 esté abierto en el firewall.**

---

### 3. Configura el archivo `.env` de Laravel

Asegúrate de que las variables de conexión sean así:

```
DB_CONNECTION=pgsql
DB_HOST=host.docker.internal
DB_PORT=5432
DB_DATABASE=nombre_de_tu_base
DB_USERNAME=tu_usuario
DB_PASSWORD=tu_password
```

---

### 4. Construir la imagen Docker

```sh
docker build -t inventory-api .
```

---

### 5. Ejecutar el contenedor

Si ya existe un contenedor con el mismo nombre, elimínalo primero:

```sh
docker stop laravel-api
docker rm laravel-api
```

Luego ejecuta:

```sh
```

---

### 6. Verifica la aplicación

Abre tu navegador y accede a:

```
http://localhost:8080
```

---

### 7. Migraciones y comandos Artisan

Para correr migraciones o cualquier comando de Artisan dentro del contenedor:

```sh
docker exec -it laravel-api php artisan migrate
docker exec -it laravel-api php artisan storage:link
```

---

### 8. Ver logs

Para ver los logs de Laravel:

```sh
docker exec -it laravel-api tail -f storage/logs/laravel.log
```

---

### 9. Solución de problemas comunes

- **Error de conexión a la base de datos:**  
  Asegúrate de que tu PostgreSQL acepte conexiones externas y que el usuario/contraseña sean correctos.
- **El contenedor ya existe:**  
  Elimínalo con `docker rm laravel-api` antes de crear uno nuevo.
- **Permisos de archivos:**  
  Si tienes problemas de permisos, puedes dar permisos a la carpeta `storage` y `bootstrap/cache` dentro del contenedor:
  ```sh
  docker exec -it laravel-api chown -R www-data:www-data storage bootstrap/cache
  ```