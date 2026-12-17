<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

$host = 'db';
$db   = 'fc27_carrera';
$user = 'root';
$pass = 'root';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$db;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error de conexión a la BD: ' . $e->getMessage()]);
    exit;
}

$action = $_GET['action'] ?? '';
$input  = json_decode(file_get_contents('php://input'), true) ?? [];

switch ($action) {

    case 'clubes':
        $stmt = $pdo->query("
            SELECT teamid, teamname, leaguename,
                MAX(team_overallrating) AS media_equipo,
                MAX(clubworth) AS valor_club,
                MAX(domesticprestige) AS prestigio_local,
                MAX(internationalprestige) AS prestigio_int,
                MAX(youthdevelopment) AS nivel_cantera,
                COUNT(*) AS total_jugadores
            FROM modo_carrera_jugadores
            WHERE tipo_registro = 'club' AND teamid > 0
            GROUP BY teamid, teamname, leaguename
            ORDER BY teamname ASC
        ");
        echo json_encode($stmt->fetchAll());
        break;

    case 'ligas':
        $stmt = $pdo->query("
            SELECT DISTINCT leaguename
            FROM modo_carrera_jugadores
            WHERE tipo_registro = 'club' AND leaguename IS NOT NULL AND leaguename != ''
            ORDER BY leaguename ASC
        ");
        echo json_encode($stmt->fetchAll(PDO::FETCH_COLUMN));
        break;

    case 'carreras':
        $stmt = $pdo->query("SELECT * FROM carreras ORDER BY id DESC");
        echo json_encode($stmt->fetchAll());
        break;

    case 'crear_carrera':
        $nombre       = trim($input['nombre_carrera'] ?? 'Mi Modo Carrera');
        $teamid       = (int)($input['teamid'] ?? 0);
        $temporada    = (int)($input['temporada_actual'] ?? 2026);
        $presupuesto  = (int)($input['presupuesto'] ?? 0);
        $tipo_carrera = ($input['tipo_carrera'] ?? 'un_equipo') === 'varios_equipos' ? 'varios_equipos' : 'un_equipo';

        if ($teamid <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Debes seleccionar un equipo válido.']);
            exit;
        }

        $info = $pdo->prepare("SELECT teamname, leaguename FROM modo_carrera_jugadores WHERE teamid = ? LIMIT 1");
        $info->execute([$teamid]);
        $club = $info->fetch();
        if (!$club) {
            http_response_code(404);
            echo json_encode(['error' => 'Equipo no encontrado.']);
            exit;
        }

        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare("
                INSERT INTO carreras (nombre_carrera, tipo_carrera, teamid, teamname, leaguename, temporada_actual, presupuesto)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([$nombre, $tipo_carrera, $teamid, $club['teamname'], $club['leaguename'], $temporada, $presupuesto]);
            $carrera_id = $pdo->lastInsertId();

            $clone = $pdo->prepare("
                INSERT INTO carrera_plantilla (
                    carrera_id, playerid, known_as, preferredposition1, preferredposition2,
                    age, overallrating, potential, contractvaliduntil, wage, value, releaseclause,
                    jerseynumber, pacdiv, shohan, paskic, driref, defspe, phypos, pj, goles, asistencias, calificacion
                )
                SELECT 
                    ?, playerid, known_as, preferredposition1, preferredposition2,
                    age, overallrating, potential, contractvaliduntil,
                    CAST(NULLIF(wage, '') AS UNSIGNED),
                    CAST(NULLIF(value, '') AS UNSIGNED),
                    CAST(NULLIF(releaseclause, '') AS UNSIGNED),
                    jerseynumber, pacdiv, shohan, paskic, driref, defspe, phypos, 0, 0, 0, 6.50
                FROM modo_carrera_jugadores
                WHERE teamid = ?
            ");
            $clone->execute([$carrera_id, $teamid]);

            $hist = $pdo->prepare("
                INSERT INTO carrera_historial (carrera_id, temporada, playerid, known_as, age, overallrating, potential, value)
                SELECT carrera_id, ?, playerid, known_as, age, overallrating, potential, value
                FROM carrera_plantilla WHERE carrera_id = ?
            ");
            $hist->execute([$temporada, $carrera_id]);

            $pdo->commit();
            echo json_encode(['ok' => true, 'carrera_id' => $carrera_id]);
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        break;

    case 'carrera_detalle':
        $id = (int)($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM carreras WHERE id = ?");
        $stmt->execute([$id]);
        $carrera = $stmt->fetch();
        if (!$carrera) {
            http_response_code(404);
            echo json_encode(['error' => 'Carrera no encontrada.']);
            exit;
        }
        $p = $pdo->prepare("SELECT * FROM carrera_plantilla WHERE carrera_id = ? ORDER BY overallrating DESC");
        $p->execute([$id]);
        $a = $pdo->prepare("SELECT * FROM carrera_alineacion WHERE carrera_id = ?");
        $a->execute([$id]);

        echo json_encode([
            'carrera'    => $carrera,
            'plantilla'  => $p->fetchAll(),
            'alineacion' => $a->fetchAll()
        ]);
        break;

    // Buscar cualquier jugador en la base maestra (para agregarlo manualmente a tu equipo)
    case 'buscar_jugadores':
        $q = trim($_GET['q'] ?? '');
        if (strlen($q) < 2) {
            echo json_encode([]);
            exit;
        }
        $like = "%$q%";
        $stmt = $pdo->prepare("
            SELECT playerid, known_as, full_name, teamname, preferredposition1, age, overallrating, potential
            FROM modo_carrera_jugadores
            WHERE tipo_registro = 'club' AND (known_as LIKE ? OR full_name LIKE ?)
            ORDER BY overallrating DESC
            LIMIT 20
        ");
        $stmt->execute([$like, $like]);
        echo json_encode($stmt->fetchAll());
        break;

    // Agregar jugador manualmente (sin descontar presupuesto)
    case 'agregar_jugador_manual':
        $carrera_id = (int)($input['carrera_id'] ?? 0);
        $playerid   = (int)($input['playerid'] ?? 0);
        if ($carrera_id <= 0 || $playerid <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Datos inválidos.']);
            exit;
        }
        try {
            $ins = $pdo->prepare("
                INSERT INTO carrera_plantilla (
                    carrera_id, playerid, known_as, preferredposition1, preferredposition2,
                    age, overallrating, potential, contractvaliduntil, wage, value, releaseclause,
                    jerseynumber, es_canterano, pacdiv, shohan, paskic, driref, defspe, phypos,
                    pj, goles, asistencias, calificacion
                )
                SELECT 
                    ?, playerid, known_as, preferredposition1, preferredposition2,
                    age, overallrating, potential, contractvaliduntil,
                    COALESCE(CAST(NULLIF(TRIM(REPLACE(REPLACE(REPLACE(wage, ',', ''), '$', ''), '€', '')), '') AS UNSIGNED), 0),
                    COALESCE(CAST(NULLIF(TRIM(REPLACE(REPLACE(REPLACE(value, ',', ''), '$', ''), '€', '')), '') AS UNSIGNED), 0),
                    COALESCE(CAST(NULLIF(TRIM(REPLACE(REPLACE(REPLACE(releaseclause, ',', ''), '$', ''), '€', '')), '') AS UNSIGNED), 0),
                    jerseynumber, 0, pacdiv, shohan, paskic, driref, defspe, phypos,
                    0, 0, 0, 6.50
                FROM modo_carrera_jugadores
                WHERE playerid = ? LIMIT 1
            ");
            $ins->execute([$carrera_id, $playerid]);
            echo json_encode(['ok' => true]);
        } catch (Exception $e) {
            http_response_code(400);
            echo json_encode(['error' => 'Error SQL: ' . $e->getMessage()]);
        }
        break;

    // Quitar jugador de la plantilla sin sumar presupuesto (ajuste de plantilla real al llegar a un equipo)
    case 'quitar_jugador':
        $id = (int)($input['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT carrera_id, playerid FROM carrera_plantilla WHERE id = ?");
        $stmt->execute([$id]);
        $jug = $stmt->fetch();
        if (!$jug) {
            http_response_code(404);
            echo json_encode(['error' => 'Jugador no encontrado.']);
            exit;
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM carrera_alineacion WHERE carrera_id = ? AND playerid = ?")
                ->execute([$jug['carrera_id'], $jug['playerid']]);
            $pdo->prepare("DELETE FROM carrera_plantilla WHERE id = ?")->execute([$id]);
            $pdo->commit();
            echo json_encode(['ok' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        break;

    case 'actualizar_jugador':
        $id    = (int)($input['id'] ?? 0);
        $ovr   = (int)($input['overallrating'] ?? 0);
        $pot   = (int)($input['potential'] ?? 0);
        $con   = (int)($input['contractvaliduntil'] ?? 0);
        $pj    = (int)($input['pj'] ?? 0);
        $goles = (int)($input['goles'] ?? 0);
        $asist = (int)($input['asistencias'] ?? 0);
        $calif = (float)($input['calificacion'] ?? 6.50);

        $stmt = $pdo->prepare("
            UPDATE carrera_plantilla
            SET overallrating = ?, potential = ?, contractvaliduntil = ?,
                pj = ?, goles = ?, asistencias = ?, calificacion = ?
            WHERE id = ?
        ");
        $stmt->execute([$ovr, $pot, $con, $pj, $goles, $asist, $calif, $id]);
        echo json_encode(['ok' => true]);
        break;

    case 'avanzar_temporada':
        $carrera_id   = (int)($input['carrera_id'] ?? 0);
        $nuevo_teamid = (int)($input['nuevo_teamid'] ?? 0);
        $nuevo_presup = isset($input['nuevo_presupuesto']) ? (int)$input['nuevo_presupuesto'] : null;

        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE carreras SET temporada_actual = temporada_actual + 1 WHERE id = ?")->execute([$carrera_id]);
            $temp = $pdo->prepare("SELECT temporada_actual FROM carreras WHERE id = ?");
            $temp->execute([$carrera_id]);
            $nueva_temp = (int)$temp->fetchColumn();

            if ($nuevo_teamid > 0) {
                // Cambió de equipo: cargar la plantilla del nuevo club
                $info = $pdo->prepare("SELECT teamname, leaguename FROM modo_carrera_jugadores WHERE teamid = ? LIMIT 1");
                $info->execute([$nuevo_teamid]);
                $club = $info->fetch();
                if (!$club) throw new Exception('Nuevo equipo no encontrado.');

                $sqlUpd = "UPDATE carreras SET teamid = ?, teamname = ?, leaguename = ?";
                $paramsUpd = [$nuevo_teamid, $club['teamname'], $club['leaguename']];
                if ($nuevo_presup !== null && $nuevo_presup >= 0) {
                    $sqlUpd .= ", presupuesto = ?";
                    $paramsUpd[] = $nuevo_presup;
                }
                $sqlUpd .= " WHERE id = ?";
                $paramsUpd[] = $carrera_id;
                $pdo->prepare($sqlUpd)->execute($paramsUpd);

                $pdo->prepare("DELETE FROM carrera_alineacion WHERE carrera_id = ?")->execute([$carrera_id]);
                $pdo->prepare("DELETE FROM carrera_plantilla WHERE carrera_id = ?")->execute([$carrera_id]);

                $clone = $pdo->prepare("
                    INSERT INTO carrera_plantilla (
                        carrera_id, playerid, known_as, preferredposition1, preferredposition2,
                        age, overallrating, potential, contractvaliduntil, wage, value, releaseclause,
                        jerseynumber, pacdiv, shohan, paskic, driref, defspe, phypos, pj, goles, asistencias, calificacion
                    )
                    SELECT 
                        ?, playerid, known_as, preferredposition1, preferredposition2,
                        age, overallrating, potential, contractvaliduntil,
                        CAST(NULLIF(wage, '') AS UNSIGNED),
                        CAST(NULLIF(value, '') AS UNSIGNED),
                        CAST(NULLIF(releaseclause, '') AS UNSIGNED),
                        jerseynumber, pacdiv, shohan, paskic, driref, defspe, phypos, 0, 0, 0, 6.50
                    FROM modo_carrera_jugadores
                    WHERE teamid = ?
                ");
                $clone->execute([$carrera_id, $nuevo_teamid]);
            } else {
                // Sigue en el mismo equipo
                $pdo->prepare("UPDATE carrera_plantilla SET age = age + 1, pj = 0, goles = 0, asistencias = 0, calificacion = 6.50 WHERE carrera_id = ?")->execute([$carrera_id]);
            }

            $hist = $pdo->prepare("
                INSERT INTO carrera_historial (carrera_id, temporada, playerid, known_as, age, overallrating, potential, value)
                SELECT carrera_id, ?, playerid, known_as, age, overallrating, potential, value
                FROM carrera_plantilla WHERE carrera_id = ?
                ON DUPLICATE KEY UPDATE
                    age = VALUES(age), overallrating = VALUES(overallrating),
                    potential = VALUES(potential), value = VALUES(value)
            ");
            $hist->execute([$nueva_temp, $carrera_id]);

            $pdo->commit();
            echo json_encode(['ok' => true, 'nueva_temporada' => $nueva_temp]);
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        break;

    case 'guardar_tactica':
        $carrera_id = (int)($input['carrera_id'] ?? 0);
        $formacion  = $input['formacion'] ?? '4-3-3 (Contención)';
        $estilo_def = $input['estilo_defensivo'] ?? 'Estándar (Equilibrado)';
        $estilo_atq = $input['estilo_ataque'] ?? 'Equilibrado';
        $linea      = (int)($input['linea_defensiva'] ?? 50);
        $anchura    = (int)($input['anchura'] ?? 50);
        $slots      = $input['slots'] ?? [];

        $pdo->beginTransaction();
        try {
            $pdo->prepare("
                UPDATE carreras
                SET formacion = ?, estilo_defensivo = ?, estilo_ataque = ?, linea_defensiva = ?, anchura = ?
                WHERE id = ?
            ")->execute([$formacion, $estilo_def, $estilo_atq, $linea, $anchura, $carrera_id]);

            $pdo->prepare("DELETE FROM carrera_alineacion WHERE carrera_id = ?")->execute([$carrera_id]);
            $ins = $pdo->prepare("
                INSERT INTO carrera_alineacion (carrera_id, slot_posicion, playerid, instruccion)
                VALUES (?, ?, ?, ?)
            ");
            foreach ($slots as $s) {
                $ins->execute([$carrera_id, $s['slot_posicion'], (int)$s['playerid'], $s['instruccion'] ?? '']);
            }
            $pdo->commit();
            echo json_encode(['ok' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        break;

    // 8. Recomendador IA de Fichajes (búsqueda por nombre ignora filtros)
    case 'recomendar_fichajes':
        $carrera_id = (int)($_GET['carrera_id'] ?? 0);
        $q          = trim($_GET['q'] ?? '');
        $pos        = trim($_GET['pos'] ?? '');
        $ligas_raw  = trim($_GET['ligas'] ?? '');
        $ligas      = $ligas_raw !== '' ? array_values(array_filter(array_map('trim', explode('||', $ligas_raw)))) : [];
        $min_edad   = (int)($_GET['min_edad'] ?? 15);
        $max_edad   = (int)($_GET['max_edad'] ?? 25);
        $min_ovr    = (int)($_GET['min_ovr'] ?? 0);
        $max_ovr    = (int)($_GET['max_ovr'] ?? 99);
        $max_val    = (int)($_GET['max_valor'] ?? 0);

        if ($min_edad < 15) $min_edad = 15;
        if ($max_edad < $min_edad) $max_edad = $min_edad;
        if ($max_ovr <= 0) $max_ovr = 99;
        if ($max_ovr < $min_ovr) $max_ovr = $min_ovr;

        $c = $pdo->prepare("SELECT * FROM carreras WHERE id = ?");
        $c->execute([$carrera_id]);
        $carrera = $c->fetch();
        $presupuesto = $max_val > 0 ? $max_val : (int)($carrera['presupuesto'] ?? 0);

        $valExpr = "CASE 
            WHEN COALESCE(CAST(NULLIF(TRIM(REPLACE(REPLACE(REPLACE(value, ',', ''), '$', ''), '€', '')), '') AS DECIMAL(15,2)), 0) > 0 
                THEN CAST(TRIM(REPLACE(REPLACE(REPLACE(value, ',', ''), '$', ''), '€', '')) AS DECIMAL(15,2))
            ELSE ROUND(
                GREATEST(50000, POW(1.18, overallrating - 50) * 100000 * 
                CASE 
                    WHEN age <= 21 THEN 1.35
                    WHEN age <= 24 THEN 1.15
                    WHEN age <= 28 THEN 1.00
                    WHEN age <= 31 THEN 0.70
                    ELSE 0.40
                END), -3)
        END";

        $wageExpr = "CASE 
            WHEN COALESCE(CAST(NULLIF(TRIM(REPLACE(REPLACE(REPLACE(wage, ',', ''), '$', ''), '€', '')), '') AS DECIMAL(15,2)), 0) > 0 
                THEN CAST(TRIM(REPLACE(REPLACE(REPLACE(wage, ',', ''), '$', ''), '€', '')) AS DECIMAL(15,2))
            ELSE ROUND(GREATEST(500, POW(1.16, overallrating - 50) * 800), -2)
        END";

        $sql = "
            SELECT playerid, known_as, teamname, leaguename, nationality, preferredposition1,
                age, overallrating, potential, growth_margin,
                $valExpr AS valor, $wageExpr AS salario, contractvaliduntil,
                (potential * 1.5 + growth_margin * 2 - age * 0.5) AS ia_score
            FROM modo_carrera_jugadores
            WHERE tipo_registro = 'club'
              AND playerid NOT IN (SELECT playerid FROM carrera_plantilla WHERE carrera_id = ?)
        ";
        $params = [$carrera_id];

        if ($q !== '') {
            // Si buscas por nombre, IGNORA edad, OVR, liga, posición y presupuesto
            $like = "%$q%";
            $sql .= " AND (known_as LIKE ? OR full_name LIKE ?)";
            $params[] = $like;
            $params[] = $like;
            $sql .= " ORDER BY (known_as LIKE ?) DESC, ia_score DESC LIMIT 25";
            $params[] = "$q%";
        } else {
            // Si NO escribiste nombre, aplica todos los filtros normales
            $sql .= " AND age >= ? AND age <= ? AND overallrating >= ? AND overallrating <= ?";
            $params[] = $min_edad;
            $params[] = $max_edad;
            $params[] = $min_ovr;
            $params[] = $max_ovr;

            if ($pos !== '') {
                $sql .= " AND (preferredposition1 = ? OR preferredposition2 = ?)";
                $params[] = $pos;
                $params[] = $pos;
            }
            if (!empty($ligas)) {
                $placeholders = implode(',', array_fill(0, count($ligas), '?'));
                $sql .= " AND leaguename IN ($placeholders)";
                $params = array_merge($params, $ligas);
            }
            if ($presupuesto > 0) {
                $sql .= " AND ($valExpr <= ?)";
                $params[] = $presupuesto;
            }
            $sql .= " ORDER BY ia_score DESC LIMIT 25";
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode([
            'presupuesto_usado' => $presupuesto,
            'total_encontrados' => $stmt->rowCount(),
            'recomendaciones'   => $stmt->fetchAll()
        ]);
        break;

    case 'fichar_jugador':
        $carrera_id = (int)($input['carrera_id'] ?? 0);
        $playerid   = (int)($input['playerid'] ?? 0);
        $precio     = (int)($input['precio'] ?? 0);
        $salario    = (int)($input['salario'] ?? 0);

        $c = $pdo->prepare("SELECT presupuesto, temporada_actual FROM carreras WHERE id = ?");
        $c->execute([$carrera_id]);
        $carrera = $c->fetch();
        if (!$carrera) { http_response_code(404); echo json_encode(['error' => 'Carrera no encontrada.']); exit; }
        if ($precio > (int)$carrera['presupuesto']) { http_response_code(400); echo json_encode(['error' => 'Presupuesto insuficiente.']); exit; }

        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare("
                INSERT INTO carrera_plantilla (
                    carrera_id, playerid, known_as, preferredposition1, preferredposition2,
                    age, overallrating, potential, contractvaliduntil, wage, value, releaseclause,
                    jerseynumber, es_canterano, pacdiv, shohan, paskic, driref, defspe, phypos,
                    pj, goles, asistencias, calificacion
                )
                SELECT 
                    ?, playerid, known_as, preferredposition1, preferredposition2,
                    age, overallrating, potential, GREATEST(contractvaliduntil, ? + 4),
                    ?, ?, 0, jerseynumber, 0,
                    pacdiv, shohan, paskic, driref, defspe, phypos,
                    0, 0, 0, 6.50
                FROM modo_carrera_jugadores
                WHERE playerid = ? LIMIT 1
            ");
            $ins->execute([$carrera_id, (int)$carrera['temporada_actual'], $salario, $precio, $playerid]);
            $pdo->prepare("UPDATE carreras SET presupuesto = presupuesto - ? WHERE id = ?")->execute([$precio, $carrera_id]);
            $pdo->commit();
            echo json_encode(['ok' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['error' => 'Error al fichar: ' . $e->getMessage()]);
        }
        break;

    case 'vender_jugador':
        $id     = (int)($input['id'] ?? 0);
        $precio = (int)($input['precio'] ?? 0);
        $stmt = $pdo->prepare("SELECT carrera_id, playerid FROM carrera_plantilla WHERE id = ?");
        $stmt->execute([$id]);
        $jug = $stmt->fetch();
        if (!$jug) { http_response_code(404); echo json_encode(['error' => 'Jugador no encontrado.']); exit; }

        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM carrera_alineacion WHERE carrera_id = ? AND playerid = ?")->execute([$jug['carrera_id'], $jug['playerid']]);
            $pdo->prepare("DELETE FROM carrera_plantilla WHERE id = ?")->execute([$id]);
            $pdo->prepare("UPDATE carreras SET presupuesto = presupuesto + ? WHERE id = ?")->execute([$precio, $jug['carrera_id']]);
            $pdo->commit();
            echo json_encode(['ok' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
        break;

    case 'agregar_canterano':
        $carrera_id = (int)($input['carrera_id'] ?? 0);
        $nombre     = trim($input['known_as'] ?? '');
        $pos        = trim($input['pos'] ?? 'CM');
        $edad       = (int)($input['age'] ?? 16);
        $ovr        = (int)($input['overallrating'] ?? 58);
        $pot        = (int)($input['potential'] ?? 84);
        $salario    = (int)($input['wage'] ?? 500);

        if ($carrera_id <= 0 || $nombre === '') { http_response_code(400); echo json_encode(['error' => 'Faltan datos.']); exit; }
        $c = $pdo->prepare("SELECT temporada_actual FROM carreras WHERE id = ?");
        $c->execute([$carrera_id]);
        $temp = (int)$c->fetchColumn();
        $fakeId = -1 * (int)(microtime(true) * 100);

        $ins = $pdo->prepare("
            INSERT INTO carrera_plantilla (
                carrera_id, playerid, known_as, preferredposition1, age,
                overallrating, potential, contractvaliduntil, wage, value,
                es_canterano, pacdiv, shohan, paskic, driref, defspe, phypos,
                pj, goles, asistencias, calificacion
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, 65, 55, 60, 62, 55, 58, 0, 0, 0, 6.50)
        ");
        $ins->execute([$carrera_id, $fakeId, $nombre, $pos, $edad, $ovr, $pot, $temp + 3, $salario]);
        echo json_encode(['ok' => true]);
        break;
    // 12. Ficha completa de un jugador para el modal de detalle
    case 'jugador_info':
        $playerid = (int)($_GET['playerid'] ?? 0);
        if ($playerid <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'ID de jugador inválido.']);
            exit;
        }

        $valExpr = "CASE 
            WHEN COALESCE(CAST(NULLIF(TRIM(REPLACE(REPLACE(REPLACE(value, ',', ''), '$', ''), '€', '')), '') AS DECIMAL(15,2)), 0) > 0 
                THEN CAST(TRIM(REPLACE(REPLACE(REPLACE(value, ',', ''), '$', ''), '€', '')) AS DECIMAL(15,2))
            ELSE ROUND(
                GREATEST(50000, POW(1.18, overallrating - 50) * 100000 * 
                CASE 
                    WHEN age <= 21 THEN 1.35
                    WHEN age <= 24 THEN 1.15
                    WHEN age <= 28 THEN 1.00
                    WHEN age <= 31 THEN 0.70
                    ELSE 0.40
                END), -3)
        END";

        $wageExpr = "CASE 
            WHEN COALESCE(CAST(NULLIF(TRIM(REPLACE(REPLACE(REPLACE(wage, ',', ''), '$', ''), '€', '')), '') AS DECIMAL(15,2)), 0) > 0 
                THEN CAST(TRIM(REPLACE(REPLACE(REPLACE(wage, ',', ''), '$', ''), '€', '')) AS DECIMAL(15,2))
            ELSE ROUND(GREATEST(500, POW(1.16, overallrating - 50) * 800), -2)
        END";

        $stmt = $pdo->prepare("
            SELECT 
                playerid, known_as, full_name, teamname, leaguename, nationality,
                preferredposition1, preferredposition2, age, overallrating, potential,
                growth_margin, contractvaliduntil,
                pacdiv, shohan, paskic, driref, defspe, phypos,
                $valExpr AS valor,
                $wageExpr AS salario
            FROM modo_carrera_jugadores
            WHERE playerid = ?
            LIMIT 1
        ");
        $stmt->execute([$playerid]);
        $jug = $stmt->fetch();

        if (!$jug) {
            http_response_code(404);
            echo json_encode(['error' => 'Jugador no encontrado.']);
            exit;
        }
        echo json_encode($jug);
        break;

    default:
        echo json_encode(['status' => 'API Modo Carrera FC 27 activa']);
        break;
}