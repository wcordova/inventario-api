# 🛠️ Pasos previos para iniciar el proyecto Laravel

Antes de iniciar el desarrollo, asegúrate de tener configurado tu entorno adecuadamente. Aquí algunos pasos recomendados:

## ✅ Requisitos previos

- PHP >= 8.1
- Composer
- Node.js y npm (para frontend)
- Extensiones PHP requeridas por Laravel:
  - `pdo`
  - `mbstring`
  - `openssl`
  - `tokenizer`
  - `xml`
  - `ctype`
  - `json`
  - `bcmath`
  - `fileinfo`

## 🔄 Actualizar Composer

Ejecuta el siguiente comando para asegurarte de que Composer esté actualizado:

```bash
composer self-update
```

##📥 Instalar dependencias del proyecto
Ejecuta los siguientes comandos dentro del directorio raíz del proyecto:

```bash
composer install
npm install
```

Es necesario agregar una entrada en el archivo `hosts` para emular correctamente el multitenancy por subdominio.

**En Windows:**

Ruta del archivo:
C:\Windows\System32\drivers\etc\hosts


Agrega la siguiente línea:

127.0.0.1 demo.localhost

⚙️ Configurar archivo .env

Copia el archivo .env.example a .env:

Genera la clave de la aplicación:

```bash
php artisan key:generate
```

🚀 Levantar entorno local
Para iniciar el servidor de desarrollo:

```bash
php artisan serve
```

## 🔄 Actualizar Composer

```bash
composer self-update
```

## 🔄 Ejecutar los scripts

Se recomienda mantener los scripts SQL en archivos separados dentro del directorio `docs/`.

- 📄 [Esquema principal](docs/initSchema.sql): contiene la creación de las tablas `tenants` y `users`, así como otros objetos necesarios en `master_inventory_db`.
- 📄 [Procedure Negocio Inventario](docs/procedure.sql): contiene el procedure `procedure` para generar dinámicamente el esquema de cada tenant.

### ▶️ Ejecutar el procedure

Una vez cargado el procedimiento almacenado en tu base de datos, puedes crear un nuevo esquema de inventario para un negocio con:

```sql
CALL master_inventory_db.createtenantinventoryschema('demo');