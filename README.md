# ⚽ FC 27 Career Mode Manager (Docker + PHP + MySQL)

Herramienta web local para gestionar tu **Modo Carrera de DT en FC 27** con persistencia real en MySQL mediante Docker. Evoluciona de un simple explorador de jugadores CSV a un simulador de gestión deportiva estilo *Football Manager / FC IQ*.

---

## ✨ Características Principales

* **Multi-Carrera & Modo "DT Trotamundos":** Crea carreras fijas en un solo equipo o cambia de club cada temporada/dos temporadas cargando la nueva plantilla base.
* **Gestión de Plantilla y Cantera:**
  * Edición en vivo de `OVR`, `POT`, año de contrato y estadísticas de temporada (`PJ`, `Goles`, `Asistencias`, `Calificación`).
  * **Fichajes y Ventas Dinámicos:** Compra y vende jugadores descontando o sumando automáticamente a tu presupuesto.
  * **Academia / Cantera:** Sube jugadores desde la cantera con su etiqueta identificadora `CANTERA`.
  * **Ajuste Manual (BD):** Busca cualquier jugador de la base de datos maestra y decide si lo compraste (con costo) o si solo lo agregas al club.
* **Pizarra Táctica con Asistente IA (FC IQ):**
  * Múltiples formaciones interactivas con roles y enfoques específicos por posición.
  * **Análisis por Atributos Reales:** La IA evalúa a cada titular según sus stats reales (`PAC`, `SHO`, `PAS`, `DRI`, `DEF`, `PHY`) para recomendarte y aplicar su rol óptimo.
* **Scouting Inteligente:** Filtrado por múltiples ligas, rango de edad, OVR y valor de mercado, además de búsqueda directa por nombre (que ignora los filtros primarios para encontrar a cualquier jugador al instante) y modal de ficha completa.
* **Persistencia Total:**
  * Volumen persistente en Docker (`mysql_data`) para conservar todo tu progreso entre reinicios.
  * `localStorage` en el navegador para mantener tu carrera y pestaña activa al recargar con `F5`.
* **Interfaz Moderna:** Diseño oscuro responsivo con barra lateral colapsable.

---

## 🛠️ Stack Tecnológico

* **Backend:** PHP (API REST en `src/api.php`)
* **Base de Datos:** MySQL 8.0 (`fc27_carrera`)
* **Frontend:** HTML5, Tailwind CSS, JavaScript Vanilla, Lucide Icons
* **Infraestructura:** Docker & Docker Compose (incluye phpMyAdmin)

---

## 📂 Estructura del Proyecto

```text
Modo_Carrera/
├── data/                   # Archivos CSV de origen (no versionados si son muy pesados)
├── src/
│   ├── api.php             # API REST (CRUD de carreras, fichajes, tácticas, scouting)
│   ├── carrera.html        # Panel principal del Modo Carrera
│   └── index.html          # Explorador CSV inicial
├── Dockerfile              # Imagen de PHP + Apache
├── docker-compose.yml      # Servicios: web, db (MySQL), phpmyadmin
├── .gitignore
└── README.md
```

---

## 🚀 Instalación y Uso

1. **Clonar el repositorio:**
   ```bash
   git clone https://github.com/TU_USUARIO/TU_REPO.git
   cd TU_REPO
   ```

2. **Levantar los contenedores con Docker:**
   ```bash
   docker compose up -d
   ```

3. **Acceder a las aplicaciones:**
   * **Modo Carrera Manager:** `http://127.0.0.1:8080/carrera.html`
   * **Explorador CSV:** `http://127.0.0.1:8080/index.html`
   * **phpMyAdmin:** `http://127.0.0.1:8081` (Usuario: `root` | Contraseña: `root`)

4. **Apagar sin perder datos:**
   ```bash
   docker compose down
   ```
   > **Importante:** Nunca uses `docker compose down -v` si quieres conservar tu base de datos, ya que la bandera `-v` elimina el volumen `mysql_data`.

---

## 🗺️ Próximos Pasos (Roadmap)

* [ ] Conexión de MySQL (`localhost:3306`) a **Power BI** para dashboards de rendimiento y evolución por temporada.
* [ ] Historial de campeonatos y trofeos por club.
* [ ] Gráficas interactivas de progresión de `OVR` y valor de mercado.
