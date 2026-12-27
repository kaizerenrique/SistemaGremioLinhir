<p align="center">
    <a href="#" target="_blank">
        <img src="https://drive.google.com/uc?export=download&id=1eCCIrPRB9jp3qjfr1jzjHtz2qqnkGC2k" width="300" alt="Logo Linhir">
    </a>
</p>

# ⚔️ Linhir - Sistema de Gestión para Gremios de Albion Online

**Linhir** es una plataforma web integral desarrollada para optimizar la gestión y la comunidad del gremio del mismo nombre en *Albion Online* (Servidor West, ciudad de Fort Sterling). El sistema integra sincronización en tiempo real con la API oficial del juego, análisis profundo de batallas, gestión financiera, autenticación con Discord y herramientas administrativas avanzadas para los oficiales del gremio.

[![Laravel Version](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com)
[![Livewire Version](https://img.shields.io/badge/Livewire-3.x-4e56a6.svg)](https://livewire.laravel.com)
[![PHP Version](https://img.shields.io/badge/PHP-^8.2-777bb4.svg)](https://php.net)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind-3.x-38bdf8.svg)](https://tailwindcss.com)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)

---

## 📋 Tabla de Contenidos

- [Características Principales](#-características-principales)
- [Inteligencia y Análisis Bélico](#-inteligencia-y-análisis-bélico)
- [Módulos de Gestión](#-módulos-de-gestión)
- [Tecnologías Utilizadas](#-tecnologías-utilizadas)
- [Comandos Programados](#-comandos-programados)
- [Estructura del Proyecto](#-estructura-del-proyecto)
- [Autores](#-autores)

---

## 🚀 Características Principales

*   **🔐 Autenticación Multi-Vía**: Inicio de sesión tradicional (email/contraseña) o mediante **Discord OAuth2** (Socialite).
*   **🤖 Integración Total con Discord**: Envío de reportes de batalla, gestión de roles automáticos (Oficial/Miembro), notificaciones de blog, estado del servidor y alertas de cumpleaños a través de Webhooks y la API del Bot.
*   **🔄 Sincronización Automática (Albion API)**: Consumo de la API de `gameinfo.albiononline.com` para actualizar miembros, batallas, precio del oro, y estadísticas de por vida (PVE, PVP, Recolección, Crafteo).
*   **🏆 Sistema de Puntos y Tareas**: Los oficiales pueden crear tareas. Los usuarios las completan, envían evidencias y los oficiales las aprueban. Todo se refleja en un ranking de puntos.
*   **🎯 Gestión de CTAs (Call to Action)**: Creación de actividades desde la web o el bot, asignación de armas específicas por composición (con soporte para emojis de Discord), y publicación automática con botones interactivos en Discord. Desde la web se puede asignar tanto a miembros de Linhir como a personajes aliados registrados (con Discord vinculado); la lista muestra la etiqueta del gremio para distinguirlos.
*   **🏦 Módulo Bancario**: Lleva el control del ledger del gremio (ingresos/egresos), el saldo personal de cada miembro y gestiona las solicitudes de retiro de los mismos.

---

## 🛡️ Inteligencia y Análisis Bélico (War Room)

El sistema cuenta con un ecosistema avanzado para analizar el rendimiento en PvP:

1.  **Listado de Batallas y Detalle**: Análisis de kills, daño, curación y desglose por gremio/alianza.
2.  **Equipamiento Perdido (Gear Loss Tracker)**: Extrae de los `KillEvents` qué ítems exactos perdió cada miembro de Linhir en una batalla, agrupándolos con sus íconos y cantidades (Tier y Encantamiento). Cada muerte muestra su propio botón *Solicitud de reequipos*, que registra la solicitud para ese `KillEvent` sin salir del reporte.
3.  **Reporte Multi-Batalla (Campañas)**: Selección manual de múltiples reportes para concatenarlos. Deduplica jugadores (por su `player_id`), sumando sus kills y muertes a lo largo de varios días o sesiones, calculando bajas-únicas vs muertes-evento. Incluye el bloque *Equipamiento Perdido por Linhir* concatenado por miembro, con los ítems de cada muerte y su propio botón *Solicitud de reequipos*.
4.  **Análisis de Guerra H2H (Head-to-Head)**: Panel para seleccionar un rango de fechas y un gremio enemigo. Cruza los `KillEvents` para determinar:
    *   Kills de Linhir vs Kills del Enemigo.
    *   Avg IP en el intercambio.
    *   Top Asesinos de ambos lados.
    *   "Piñatas" (miembros de Linhir que más mueren) y las víctimas favoritas del enemigo.
5.  **Análisis de Guerra de Alianzas (H2H)**: Réplica del análisis anterior a nivel de alianza (por defecto HRL), seleccionando una alianza enemiga. Incluye scoreboard, tops, desglose por gremio de cada alianza (kills, muertes, jugadores y K/D), kills H2H por batalla y filtro opcional para limitar el análisis a un gremio de cualquiera de los dos lados.
6.  **Envío a Discord**: Cualquier reporte multi-batalla o análisis puede ser enviado automáticamente como un *Embed* formateado a un canal de Discord.

---

## 🧩 Módulos de Gestión

### 📊 Dashboard Administrativo (`/admin/dashboard`)
Panel central para oficiales con KPIs en tiempo real:
*   Precio del oro, Banco Gremial, y K/D semanal del gremio.
*   Total de integrantes, porcentaje de vinculación Web/Discord y último miembro en ingresar.
*   Top Recolector de la semana (basado en `EspecialidadSemanal`).
*   Accesos rápidos a Próximas CTAs, Reportes de Tareas pendientes y Solicitudes de Retiro.

### 💼 Módulo de Administración y Comunidad
*   **Linhir (Miembros)**: Tabla completa de miembros, fama, saldo, vinculación, y edición de cumpleaños.
*   **Usuarios y Roles**: CRUD completo con sistema de permisos (Spatie).
*   **Discord Server**: Visualización de miembros del servidor, roles y vinculación con la web.
*   **Gestión de Tareas**: Crear, editar y desactivar tareas de la comunidad.
*   **Gestión de Reequipos**: Solicitudes basadas en muertes sincronizadas, revisión por oficiales y registro de entrega.
*   **Propiedades y cofres**: Administración de islas, HO, edificios/casas, mapas privados de ubicación y personajes asignados (hasta dos por cofre). Las salidas del gremio generan revisiones para que un oficial conserve o libere cada asignación sin borrar el cofre ni su historial.

### 🤖 API de tareas, reportes y puntos

La API para el bot de tareas usa autenticación Sanctum Bearer bajo el prefijo `/api/bot`.
El token necesita las abilities `read` y `write` para usar todas las operaciones:

| Ability | Método y ruta | Operación |
| :--- | :--- | :--- |
| `read` | `GET /api/bot/tasks` | Listar tareas activas |
| `write` | `POST /api/bot/tasks` | Crear una tarea |
| `write` | `PUT /api/bot/tasks/{id}` | Editar una tarea |
| `write` | `DELETE /api/bot/tasks/{id}` | Desactivar una tarea |
| `write` | `POST /api/bot/reports` | Enviar un reporte de tarea |
| `read` | `GET /api/bot/reports/pending` | Listar reportes pendientes |
| `write` | `PUT /api/bot/reports/{id}/approve` | Aprobar un reporte |
| `write` | `PUT /api/bot/reports/{id}/reject` | Rechazar un reporte |
| `read` | `GET /api/bot/ranking` | Consultar el ranking |
| `read` | `GET /api/bot/points/{discord_user_id}` | Consultar puntos de un miembro |
| `write` | `POST /api/bot/points/add` | Añadir puntos |
| `write` | `POST /api/bot/points/spend` | Gastar puntos |
| `read` | `GET /api/bot/points/history/{discord_user_id}` | Consultar movimientos de puntos |

Además de las abilities del token, la cuenta web propietaria del token debe tener `manage_tasks`
para crear, editar o desactivar tareas; `review_reports` para revisar reportes; y `manage_points`
para consultar historiales o modificar puntos. Las aprobaciones y ajustes manuales también validan
que el usuario de Discord indicado esté vinculado a una cuenta web con el permiso correspondiente.
Para registrar personajes, el token debe tener la ability `write`; actívala en la gestión de tokens
API de la web. Si un token ya existía, actualiza sus permisos para incluir `write` (y `read` para
consultas); no es necesario volver a vincular la cuenta de Discord.

### ⚔️ API y módulo de reequipos

El módulo web `/admin/reequipos` permite revisar solicitudes por muerte, aprobar o rechazar con motivo,
confirmar la entrega de equipo y consultar el historial de acciones. Incluye una ficha de estadísticas
(totales por estado y muertes sin solicitud) y búsqueda por nombre con paginación independiente para
solicitudes y muertes elegibles. Las solicitudes también pueden registrarse desde el reporte de batalla
o el reporte multi-batalla: cada muerte de Linhir muestra su propio botón *Solicitud de reequipos*,
disponible para oficiales o para el miembro vinculado a esa muerte. El permiso `manage_reequipments`
se asigna a Administrador, Oficial y Sub-Oficial.

Antes de habilitar el módulo en producción, ejecuta `php artisan migrate --force` y
`php artisan db:seed --class=ConfiguracionUserSeeder --force` para crear las tablas y asignar el
permiso a los roles existentes.

El bot utiliza autenticación Sanctum Bearer con las abilities `read` y `write`. Las muertes se
ofrecen para reequipo cuando pertenecen al gremio configurado en `LINHIR_GREMIO_ID` y tienen equipo
de víctima. Los nombres de los ítems se publican en español: `app:sync-item-names` completa
`localized_names` desde el catálogo público de Albion y usa la API oficial como respaldo. Se detectan tanto las muertes dentro de batallas (`app:sync-battles`) como los
enfrentamientos que Albion no registra como batalla (`app:sync-kill-events`, que consulta las
muertes recientes de los miembros en tandas rotativas). La solicitud se identifica por el ID del
evento de Albion y no puede duplicarse. El botón de Discord debe enviar el ID de Discord del usuario
que lo pulsó; Linhir valida que tenga vinculado al personaje muerto. Solicitar para otra persona
requiere que el actor tenga `manage_reequipments` o uno de los roles Administrador, Oficial o
Sub-Oficial. El bot verifica el rol de Discord antes de actuar y envía `actor_is_officer`; la web
acepta esa confirmación porque el endpoint solo es accesible con el token del bot. Si un oficial
pulsa el botón sin indicar el destinatario, la web resuelve el Discord del personaje fallecido.

La sincronización con Albion se serializa con un lock de caché y reintenta ante respuestas
`429`/`5xx`; además, un fallo puntual ya no cancela el resto del lote de batallas. El equipo se
guarda de forma idempotente por evento, rol y slot (con índice único), así que reprocesar una
batalla no duplica ítems. En el reporte, el set perdido agrupa por ítem real y muestra tier y
encantamiento (`T6.2`), por lo que las variantes no se suman entre sí. Es obligatorio
mantener activos el scheduler (`php artisan schedule:run` cada minuto) y un worker de colas
(`php artisan queue:work`) para que las muertes lleguen al canal de Discord.

| Ability | Método y ruta | Operación |
| :--- | :--- | :--- |
| `read` | `GET /api/bot/reequipments/announcements/pending` | Obtener muertes elegibles aún no anunciadas |
| `write` | `POST /api/bot/reequipments/events/{eventId}/announced` | Registrar el mensaje publicado (`channel_id`, `message_id`) |
| `write` | `POST /api/bot/reequipments/requests` | Crear una solicitud (`event_id`, `actor_discord_user_id`; opcional `requested_for_discord_user_id`) |
| `read` | `GET /api/bot/reequipments/requests/pending?reviewer_discord_user_id={id}` | Listar pendientes para un oficial |
| `write` | `POST /api/bot/reequipments/requests/{requestId}/approve` | Aprobar (`actor_discord_user_id`, notas opcionales) |
| `write` | `POST /api/bot/reequipments/requests/{requestId}/reject` | Rechazar (`actor_discord_user_id`, `reason`) |
| `write` | `POST /api/bot/reequipments/requests/{requestId}/deliver` | Registrar entrega (`actor_discord_user_id`, notas opcionales) |

El canal de anuncios se configura en el bot, no en la web. El registro de una solicitud conserva los
IDs de Discord y Albion; las decisiones y la entrega quedan en un historial auditable. Esta primera
fase gestiona entrega de equipo, no pagos en plata.

### 🏠 Propiedades, cofres y API de consulta

El módulo `/admin/cofres` permite administrar propiedades de tipo isla gremial, isla personal y HO,
registrar edificios/casas y cargar imágenes privadas que muestran la ubicación de cada cofre. Cada
cofre admite hasta dos personajes para contemplar alters; no se registra el contenido del cofre.
Las bajas de miembros generan una revisión visible para los oficiales. La decisión de liberar una
asignación no elimina la propiedad, el edificio, el cofre ni el historial.

El permiso `manage_chests` está asignado a Administrador, Oficial y Sub-Oficial. Tras desplegar,
ejecuta `php artisan migrate --force` y
`php artisan db:seed --class=ConfiguracionUserSeeder --force`. No se debe ejecutar esta migración
contra producción antes de respaldar la base de datos. Las imágenes se guardan en el disco privado
`local`, no en una carpeta pública.

La API está preparada para una futura integración del bot. En esta fase el bot no se modifica y las
rutas solo permiten lectura con Sanctum y la ability `read`:

| Método y ruta | Operación |
| :--- | :--- |
| `GET /api/bot/chests/members/{discordUserId}` | Obtener personajes activos vinculados al Discord y sus cofres |
| `GET /api/bot/chests/characters?q={nombre}` | Buscar personajes activos de Linhir |
| `GET /api/bot/chests/characters/{albionId}` | Consultar las ubicaciones de un personaje por ID de Albion |
| `GET /api/bot/chests/properties/{property}/map` | Descargar el mapa privado de una propiedad |
| `GET /api/bot/chests/buildings/{building}/map` | Descargar el mapa privado de cofres de un edificio |

Las respuestas de personaje devuelven `character`, `assignments`, y, para cada ubicación,
`chest`, `building` y `property`. Las URL de mapas también requieren un token con ability `read`;
el futuro bot debe enviar su Bearer token al descargarlos. Las consultas excluyen personajes,
propiedades, edificios y cofres inactivos y solo incluyen miembros del `LINHIR_GREMIO_ID` configurado.

### 📝 Blog Integrado
*   Integración con la API de Google Blogger. Los artículos se renderizan en la web con la paleta de colores de Linhir y caché inteligente para optimizar el rendimiento.

### 🧮 Calculadora de Cultivos
*   Herramienta interactiva para calcular la ganancia de cultivos y hierbas (T1–T8) por cosecha. Considera el rendimiento por semilla según Premium (9 vs. 4.5) y su tiempo de crecimiento (22 h vs. 44 h), el uso de foco, el bono de ciudad de la isla (+10% solo para los cultivos favorecidos) y el tipo de venta (orden de venta con tasa de 2.5% o venta directa).
*   El cálculo esperado de semillas retornadas no se redondea antes de valorarlo: si sobran semillas se venden y pagan impuesto; si faltan, se compran. El resumen muestra el profit total y el profit estimado por día.
*   La lógica vive en `app/Services/Farming/CropCalculator.php` y los datos de cultivos/reglas en `config/farming.php`, reutilizables para futuros sistemas de cálculo (animales, monturas, cocina, etc.).

### 🐔 Calculadora de Crianza
*   Calcula el profit diario de la granja de animales (T3–T8: gallina, cabra, ganso, carnero, cerdo y vaca) con los tres modelos de la hoja "Calculadora de Crianza V2.1": criar y vender los adultos, descuartizar el adulto para vender la carne y recolectar productos (huevos y leche; el cerdo no produce).
*   Considera las parcelas (1–16 con 9 animales cada una), Premium (impuesto 6.5 % vs. 10.5 %), uso de foco (probabilidad de cría nueva), bono de ciudad (unidades de carne y de producto), tipo de venta y la tarifa de estación que descuenta la carnicería.
*   Los precios se escriben a mano o se traen del mercado con el botón "Actualizar precios". La lógica vive en `app/Services/Farming/AnimalCalculator.php` y los datos en `config/crianza.php`.

---

## 🛠️ Tecnologías Utilizadas

*   **Backend**: PHP 8.2, Laravel 12.
*   **Frontend Dinámico**: Livewire 3 (componentes reactivos sin JavaScript complejo).
*   **Autenticación**: Laravel Jetstream + Fortify + Socialite (Discord).
*   **Base de Datos**: MySQL / MariaDB (con soporte para SQLite en testing).
*   **Estilos**: Tailwind CSS 3.
*   **Permisos**: Spatie Laravel-Permission.
*   **HTTP Client**: GuzzleHttp para consumir APIs externas (Albion, Discord).
*   **Colas (Queues)**: Procesamiento asíncrono para batallas (`ProcessBattle`), recordatorios de CTAs y envíos de eventos. En producción, mantén un worker de Laravel activo (`php artisan queue:work`).
*   **Módulo de eventos**: El bot requiere `DISCORD_BOT_TOKEN`, acceso para listar miembros (`Server Members Intent`) y permiso para enviar DMs. La selección busca en todos los miembros humanos del servidor, incluso quienes no están registrados en la web; el apodo de Discord propone el nombre del personaje y el administrador puede editarlo. Se agrega una descripción de hasta 1.400 caracteres y una imagen privada por participante (JPG, PNG o WebP, hasta 5 MB); cada persona recibe la imagen de su propio cofre junto al nombre de su amigo secreto. Al finalizar se genera un enlace privado individual para cada resultado, visible para el administrador y válido para compartir con el participante. Cada enlace funciona como credencial: quien lo tenga puede ver solo ese resultado. Vincular Discord a la cuenta administradora es opcional para enviar a participantes, pero necesario para recibir el resumen por DM. Los fallos quedan registrados para reintentar sin volver a sortear.
*   **Subida de imágenes**: Las imágenes de cofres admiten hasta 5 MB. Con Nginx configura `client_max_body_size 12m;` en el bloque `server` del sitio y valida/recarga Nginx. En PHP-FPM configura `upload_max_filesize = 10M`, `post_max_size = 12M` y `memory_limit = 256M` en `php.ini` o `.user.ini` (la `.user.ini` del proyecto define estos valores; verifica que PHP-FPM la esté leyendo) y recarga PHP-FPM. `php artisan lin:check-uploads` muestra la configuración del PHP que ejecuta el comando, que puede diferir de PHP-FPM. Para desarrollo con `artisan serve`, `composer run dev` aplica esos límites al proceso local; si se inicia manualmente, usa `php -d upload_max_filesize=10M -d post_max_size=12M -d memory_limit=256M artisan serve`.
*   **Borrado de eventos**: Los administradores pueden eliminar manualmente eventos de cualquier estado, excepto mientras se envían DMs o el resumen administrativo. El borrado elimina las asignaciones, invalida sus enlaces privados y elimina las imágenes de cofres que ya no estén asociadas a otro evento; requiere confirmación.
*   **IA (Opcional)**: Integración con Ollama (LLaMA3) para asistente interno.

---

## ⏱️ Comandos Programados

El sistema utiliza el programador de tareas de Laravel (`routes/console.php`):

| Comando | Frecuencia | Descripción |
| :--- | :--- | :--- |
| `app:integrantes-de-linhir` | Cada hora | Sincroniza miembros y estadísticas de por vida (PVE, PVP, etc.). |
| `app:sync-battles` | Cada 30 min | Busca y encola nuevas batallas para procesarlas. |
| `app:sync-alliance-battles` | Cada 30 min | Busca batallas de todos los gremios de la alianza HRL y las encola. |
| `app:sync-kill-events` | Cada 30 min | Detecta muertes recientes de Linhir, incluyendo enfrentamientos sin batalla. |
| `app:sync-item-names` | Diario | Completa los nombres en español de los ítems usados en los reequipos. |
| `app:update-especialidades-semanales` | Cada hora | Calcula la ganancia semanal de fama por especialidad. |
| `app:fama_update` | Cada hora | Actualiza la fama PvE y PvP semanal. |
| `app:update-gold-price` | Cada hora | Guarda el precio actual del Oro. |
| `app:server_check` | 15 segs (Rango) | Monitorea el estado del servidor y alerta a Discord. |
| `ctas:send-reminders` | Cada minuto | Envía DMs en Discord a los inscritos a CTAs próximas. |
| `discord:birthday-notification` | Diario | Felicita a los miembros en Discord por su cumpleaños. |
| `blog:check-new-posts` | Cada 30 min | Notifica a Discord sobre nuevos artículos en el blog. |
| `sitemap:generate` | Semanal | Genera el `sitemap.xml` para SEO. |

---

## 📁 Estructura del Proyecto

*   `app/Console/Commands/`: Comandos Artisan para sincronización y automatización.
*   `app/Jobs/`: Procesamiento en cola (ej. `ProcessBattle` para extraer equipamiento y kills).
*   `app/Livewire/`: Componentes reactivos.
    *   `Modulo/Battles/`: Batallas, Multi-Batalla, Análisis de Guerra y Análisis de Alianzas.
    *   `Modulo/Admin/`: Dashboards y gestión de Discord/Usuarios.
    *   `Modulo/Banco/`: Cuentas y retiros.
    *   `Modulo/Ctas/`: Composiciones, creación y gestión de actividades.
*   `app/Models/`: Modelos Eloquent (Battle, KillEvent, Personaje, Cta, etc.).
*   `app/Services/`: Lógica de negocio (Discord, GuildBank, Tasks, CtaEmbedBuilder, Farming).
*   `app/Traits/`: Integraciones con APIs (Albion, Discord).

---

## 👥 Autor

*   **Kaizerenrique** - *Desarrollador Principal / Fundador* - [GitHub](https://github.com/kaizerenrique)

---

## 📄 Licencia

Este proyecto es de código abierto bajo la licencia **MIT**. Si te resulta útil, ¡no dudes en darle una estrella ⭐ al repositorio o contribuir!

---

> **Linhir** - *"Un gremio de crafters y farmers en Albion Online"*