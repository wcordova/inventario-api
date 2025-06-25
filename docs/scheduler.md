# 🕒 Programación de tareas con Laravel Scheduler

Laravel utiliza un scheduler interno que necesita ser invocado **cada minuto** por el sistema operativo para ejecutar las tareas programadas (como limpieza de tokens, envío de correos, sincronización, etc.).

---

## ✅ Paso obligatorio: Configurar el sistema operativo

Laravel **no ejecuta automáticamente** sus tareas programadas. Debes asegurarte de que el siguiente comando se ejecute cada minuto:

```bash
php artisan schedule:run

Agrega esta línea (ajusta la ruta a la carpeta de tu proyecto):
* * * * * cd /ruta/a/tu/proyecto && php artisan schedule:run >> /dev/null 2>&1
