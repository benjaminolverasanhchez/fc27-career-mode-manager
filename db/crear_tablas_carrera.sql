USE fc27_carrera;

-- 1. Partidas de Modo Carrera (club, temporada, presupuesto, formación y tácticas)
CREATE TABLE IF NOT EXISTS carreras (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre_carrera VARCHAR(120) NOT NULL,
    teamid INT NOT NULL,
    teamname VARCHAR(120) NOT NULL,
    leaguename VARCHAR(120),
    temporada_actual INT DEFAULT 2026,
    presupuesto BIGINT DEFAULT 0,
    formacion VARCHAR(20) DEFAULT '4-3-3',
    estilo_defensivo VARCHAR(40) DEFAULT 'Equilibrado',
    estilo_ataque VARCHAR(40) DEFAULT 'Equilibrado',
    linea_defensiva INT DEFAULT 50,
    anchura INT DEFAULT 50,
    creada_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 2. Plantilla actual de cada carrera (aquí sí editas OVR, POT, edad y contrato)
CREATE TABLE IF NOT EXISTS carrera_plantilla (
    id INT AUTO_INCREMENT PRIMARY KEY,
    carrera_id INT NOT NULL,
    playerid INT NOT NULL,
    known_as VARCHAR(150) NOT NULL,
    preferredposition1 VARCHAR(20),
    preferredposition2 VARCHAR(20),
    age INT,
    overallrating INT,
    potential INT,
    contractvaliduntil INT,
    wage BIGINT DEFAULT 0,
    value BIGINT DEFAULT 0,
    releaseclause BIGINT DEFAULT 0,
    jerseynumber INT DEFAULT 0,
    es_canterano TINYINT(1) DEFAULT 0,
    en_prestamo TINYINT(1) DEFAULT 0,
    pacdiv INT DEFAULT 0,
    shohan INT DEFAULT 0,
    paskic INT DEFAULT 0,
    driref INT DEFAULT 0,
    defspe INT DEFAULT 0,
    phypos INT DEFAULT 0,
    UNIQUE KEY uk_carrera_jugador (carrera_id, playerid),
    FOREIGN KEY (carrera_id) REFERENCES carreras(id) ON DELETE CASCADE
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 3. Historial por temporada (para ver la evolución de cada jugador con los años)
CREATE TABLE IF NOT EXISTS carrera_historial (
    id INT AUTO_INCREMENT PRIMARY KEY,
    carrera_id INT NOT NULL,
    temporada INT NOT NULL,
    playerid INT NOT NULL,
    known_as VARCHAR(150),
    age INT,
    overallrating INT,
    potential INT,
    value BIGINT DEFAULT 0,
    UNIQUE KEY uk_hist (carrera_id, temporada, playerid),
    FOREIGN KEY (carrera_id) REFERENCES carreras(id) ON DELETE CASCADE
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 4. Alineación y titulares en la pizarra táctica
CREATE TABLE IF NOT EXISTS carrera_alineacion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    carrera_id INT NOT NULL,
    slot_posicion VARCHAR(20) NOT NULL, -- ej. GK, LB, CB1, CB2, RB, CDM, CM1, CM2, LW, ST, RW
    playerid INT NOT NULL,
    instruccion VARCHAR(120) DEFAULT '',
    UNIQUE KEY uk_slot (carrera_id, slot_posicion),
    FOREIGN KEY (carrera_id) REFERENCES carreras(id) ON DELETE CASCADE
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

SHOW TABLES;