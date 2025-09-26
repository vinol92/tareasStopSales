## Autor: Volkan Cekmez Moll | Versión: 1.0 | Creado: 2025-03-19 | Carpeta raíz: Stopsales2.0

# 1️⃣ Ejecutar los procesos automáticos (Cron Jobs)ç
Si quieres correr los procesos de AS400 y Backnet manualmente:

Ejecuta en terminal:

php tasks/ProcessAS400.php
php tasks/ProcessBacknet.php

Para automatizarlo con cron jobs, agrega esto en crontab -e:

php */5 * * * * /ruta/a/tu/proyecto/tasks/ProcessAS400.php >> /ruta/a/tu/proyecto/logs/as400.log 2>&1
php */5 * * * * /ruta/a/tu/proyecto/tasks/ProcessBacknet.php >> /ruta/a/tu/proyecto/logs/backnet.log 2>&1

Esto ejecutará los procesos cada 5 minutos y guardará los logs.

# 2️⃣ Servidor local para las vistas
Para ver los logs y ejecutar desde la interfaz, puedes usar el servidor de PHP sin especificar puerto:

php -S 127.0.0.1 -t public

Y accedes desde tu navegador:

http://127.0.0.1/logs/as400 → Ver logs de AS400.
http://127.0.0.1/logs/backnet → Ver logs de Backnet.
http://127.0.0.1/procesar/as400 → Procesar manualmente AS400.
http://127.0.0.1/procesar/backnet → Procesar manualmente Backnet.

# 3️⃣ Probar desde Postman o cURL
Puedes probar las rutas desde Postman o cURL:

Ejemplo para procesar AS400:

curl -X GET http://127.0.0.1/procesar/as400





## Autor

- **Nombre:** Volkan Cekmez Moll 
- **Versión:** 1.0
- **Since:** 2025-03-19
- **Package:** StopSales2.0
