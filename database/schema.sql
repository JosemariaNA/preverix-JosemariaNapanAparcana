-- ============================================================================
-- PREVERIX PMV — Motor de Inteligencia Comercial B2B
-- Esquema DDL para MySQL 8.x / MariaDB 10.4+ sobre XAMPP (InnoDB, utf8mb4)
--
-- Entidades del diseño (.kiro/specs/preverix-pmv/design.md):
--   1. organizacion
--   2. sede
--   3. cargo
--   4. persona
--   5. vinculo
--   6. fuente
--   7. expediente
--   8. afirmacion
--   9. celda_matriz
--  10. accion
--  11. descartes
--  12. informes
--
-- Invariantes cumplidos mediante restricciones en base de datos:
--   - INV-1: afirmacion.fuente_id es NOT NULL + FOREIGN KEY a fuente(id).
--   - INV-2: cargo tiene titulo_literal (utf8mb4_bin NOT NULL), idioma_original
--            y traduccion_es (NULL permitido).
--   - INV-3: cargo, persona y vinculo son tablas separadas; vinculo.cargo_id
--            admite NULL; persona no contiene ningún campo de cargo.
--   - INV-4: fuente.fecha_consulta es NOT NULL; fuente.fecha_dato admite NULL.
--   - INV-5: afirmacion.estado_evidencia (7 estados exactos) y
--            afirmacion.vigencia (3 vigencias exactas) validados con ENUM + CHECK.
--   - INV-6: afirmacion tiene version y es_historico; trigger BEFORE UPDATE
--            impide sobrescribir el valor de una afirmación existente.
--   - INV-8: registros simulados llevan código con prefijo 'DEMO-' (CHECK);
--            persona carece de columnas de correo y de teléfono.
-- ============================================================================

SET NAMES utf8mb4;
SET sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

CREATE DATABASE IF NOT EXISTS preverix
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE preverix;

-- Limpieza idempotente en orden inverso de dependencias
DROP TRIGGER IF EXISTS trg_afirmacion_inmutable;
DROP TABLE IF EXISTS informes;
DROP TABLE IF EXISTS descartes;
DROP TABLE IF EXISTS accion;
DROP TABLE IF EXISTS celda_matriz;
DROP TABLE IF EXISTS afirmacion;
DROP TABLE IF EXISTS expediente;
DROP TABLE IF EXISTS vinculo;
DROP TABLE IF EXISTS fuente;
DROP TABLE IF EXISTS persona;
DROP TABLE IF EXISTS cargo;
DROP TABLE IF EXISTS sede;
DROP TABLE IF EXISTS organizacion;

-- ----------------------------------------------------------------------------
-- 1. ORGANIZACION
-- ----------------------------------------------------------------------------
CREATE TABLE organizacion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    razon_social VARCHAR(255) NOT NULL,
    nombre_comercial VARCHAR(255) NOT NULL,
    alias_es VARCHAR(255) NULL DEFAULT NULL,
    alias_en VARCHAR(255) NULL DEFAULT NULL,
    dominio_oficial VARCHAR(255) NULL DEFAULT NULL,
    CONSTRAINT chk_organizacion_razon_social CHECK (CHAR_LENGTH(TRIM(razon_social)) > 0),
    CONSTRAINT chk_organizacion_nombre_comercial CHECK (CHAR_LENGTH(TRIM(nombre_comercial)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. SEDE
-- ----------------------------------------------------------------------------
CREATE TABLE sede (
    id INT AUTO_INCREMENT PRIMARY KEY,
    organizacion_id INT NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    ciudad VARCHAR(150) NOT NULL,
    pais VARCHAR(100) NOT NULL DEFAULT 'Perú',
    tipo ENUM('corporativo', 'operaciones', 'planta', 'almacen', 'otro') NOT NULL,
    CONSTRAINT fk_sede_organizacion
        FOREIGN KEY (organizacion_id) REFERENCES organizacion(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_sede_nombre CHECK (CHAR_LENGTH(TRIM(nombre)) > 0),
    CONSTRAINT chk_sede_tipo CHECK (tipo IN ('corporativo', 'operaciones', 'planta', 'almacen', 'otro'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. CARGO (INV-2, INV-3)
--   - INV-2: Tres campos de denominación: titulo_literal (original literal
--            byte a byte), idioma_original y traduccion_es (admite NULL).
--   - INV-3: Tabla independiente de persona y vinculo.
-- ----------------------------------------------------------------------------
CREATE TABLE cargo (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sede_id INT NOT NULL,
    titulo_literal VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    idioma_original ENUM('es', 'en') NOT NULL,
    traduccion_es VARCHAR(500) NULL DEFAULT NULL,
    familia_funcional ENUM('Compras', 'Contratos', 'Tecnico', 'Logistica') NOT NULL,
    nivel ENUM('Gerencia', 'Jefatura', 'Operativo') NOT NULL,
    CONSTRAINT fk_cargo_sede
        FOREIGN KEY (sede_id) REFERENCES sede(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_cargo_titulo_no_vacio CHECK (CHAR_LENGTH(TRIM(titulo_literal)) > 0),
    CONSTRAINT chk_cargo_idioma CHECK (idioma_original IN ('es', 'en')),
    CONSTRAINT chk_cargo_familia CHECK (familia_funcional IN ('Compras', 'Contratos', 'Tecnico', 'Logistica')),
    CONSTRAINT chk_cargo_nivel CHECK (nivel IN ('Gerencia', 'Jefatura', 'Operativo'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. PERSONA (INV-3, INV-8)
--   - INV-3: Tabla independiente; no contiene ningún campo de cargo.
--   - INV-8: No existen columnas de correo electrónico ni de teléfono.
--            Todo registro simulado (es_simulado = 1) debe iniciar por 'DEMO-'
--            en mayúsculas; ningún registro no simulado puede iniciar por 'DEMO-'.
-- ----------------------------------------------------------------------------
CREATE TABLE persona (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(255) NOT NULL,
    es_simulado TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT chk_persona_es_simulado CHECK (es_simulado IN (0, 1)),
    CONSTRAINT chk_persona_demo_prefijo CHECK (
        (es_simulado = 1 AND LEFT(nombre, 5) COLLATE utf8mb4_bin = 'DEMO-' AND CHAR_LENGTH(TRIM(nombre)) > 5)
        OR
        (es_simulado = 0 AND LEFT(nombre, 5) COLLATE utf8mb4_bin <> 'DEMO-' AND CHAR_LENGTH(TRIM(nombre)) > 0)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. VINCULO (INV-3)
--   - INV-3: Tabla independiente que relaciona persona, organizacion y cargo;
--            cargo_id admite NULL.
-- ----------------------------------------------------------------------------
CREATE TABLE vinculo (
    id INT AUTO_INCREMENT PRIMARY KEY,
    persona_id INT NOT NULL,
    organizacion_id INT NOT NULL,
    cargo_id INT NULL DEFAULT NULL,
    fecha_inicio DATE NULL DEFAULT NULL,
    fecha_fin DATE NULL DEFAULT NULL,
    es_vigente TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_vinculo_persona
        FOREIGN KEY (persona_id) REFERENCES persona(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_vinculo_organizacion
        FOREIGN KEY (organizacion_id) REFERENCES organizacion(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_vinculo_cargo
        FOREIGN KEY (cargo_id) REFERENCES cargo(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_vinculo_es_vigente CHECK (es_vigente IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. FUENTE (INV-4)
--   - INV-4: fecha_consulta es obligatoria (NOT NULL) y fecha_dato admite NULL.
-- ----------------------------------------------------------------------------
CREATE TABLE fuente (
    id INT AUTO_INCREMENT PRIMARY KEY,
    url VARCHAR(2048) NOT NULL,
    dominio_raiz VARCHAR(255) NOT NULL,
    tipo_fuente ENUM('oficial_cliente', 'declaracion_profesional', 'tercero', 'simulada') NOT NULL,
    autor VARCHAR(255) NULL DEFAULT NULL,
    seccion VARCHAR(255) NULL DEFAULT NULL,
    fecha_consulta DATE NOT NULL,
    fecha_dato DATE NULL DEFAULT NULL,
    CONSTRAINT chk_fuente_url_no_vacia CHECK (CHAR_LENGTH(TRIM(url)) > 0),
    CONSTRAINT chk_fuente_dominio_no_vacio CHECK (CHAR_LENGTH(TRIM(dominio_raiz)) > 0),
    CONSTRAINT chk_fuente_tipo_fuente CHECK (tipo_fuente IN ('oficial_cliente', 'declaracion_profesional', 'tercero', 'simulada'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. EXPEDIENTE
-- ----------------------------------------------------------------------------
CREATE TABLE expediente (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT NOT NULL,
    oferta TEXT NOT NULL,
    ruta ENUM('R00', 'R01', 'R00_R01') NOT NULL DEFAULT 'R00_R01',
    objetivo TEXT NOT NULL,
    sector ENUM('Mineria', 'Energia', 'Construccion', 'Industria', 'Otro') NOT NULL DEFAULT 'Mineria',
    profundidad ENUM('Estandar', 'Estrategico', 'Operativo') NOT NULL DEFAULT 'Estandar',
    idiomas VARCHAR(50) NOT NULL DEFAULT 'es,en',
    estado_hito ENUM('pendiente', 'cumplido', 'R00_pendiente', 'R00_cumplido', 'R01_pendiente', 'R01_cumplido') NOT NULL DEFAULT 'pendiente',
    CONSTRAINT uq_expediente_cliente UNIQUE (cliente_id),
    CONSTRAINT fk_expediente_cliente
        FOREIGN KEY (cliente_id) REFERENCES organizacion(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_expediente_oferta CHECK (CHAR_LENGTH(TRIM(oferta)) > 0),
    CONSTRAINT chk_expediente_objetivo CHECK (CHAR_LENGTH(TRIM(objetivo)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. AFIRMACION (INV-1, INV-5, INV-6)
--   - INV-1: fuente_id es NOT NULL + FOREIGN KEY a fuente(id).
--   - INV-5: estado_evidencia (7 valores exactos) y vigencia (3 valores exactos)
--            mediante ENUM + CHECK.
--   - INV-6: version y es_historico obligatorios + unicidad por versión +
--            trigger que bloquea actualizaciones sobre valor.
-- ----------------------------------------------------------------------------
CREATE TABLE afirmacion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT NOT NULL,
    sujeto_tipo ENUM('organizacion', 'sede', 'cargo', 'persona', 'vinculo', 'canal') NOT NULL,
    sujeto_id INT NOT NULL,
    atributo VARCHAR(150) NOT NULL,
    valor TEXT NOT NULL,
    fuente_id INT NOT NULL,
    estado_evidencia ENUM(
        'Confirmado por el cliente',
        'Declarado por el profesional',
        'Corroborado por fuentes independientes',
        'Reportado por tercero',
        'Sugerido por PREVERIX',
        'Pendiente o en conflicto',
        'Validado por el usuario'
    ) NOT NULL,
    vigencia ENUM(
        'vigente con evidencia',
        'vigencia pendiente',
        'histórico'
    ) NOT NULL DEFAULT 'vigente con evidencia',
    fecha_dato DATE NULL DEFAULT NULL,
    fecha_consulta DATE NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    es_historico TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT fk_afirmacion_expediente
        FOREIGN KEY (expediente_id) REFERENCES expediente(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_afirmacion_fuente
        FOREIGN KEY (fuente_id) REFERENCES fuente(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT uq_afirmacion_version
        UNIQUE (expediente_id, sujeto_tipo, sujeto_id, atributo, version),
    CONSTRAINT chk_afirmacion_sujeto_id CHECK (sujeto_id > 0),
    CONSTRAINT chk_afirmacion_atributo CHECK (CHAR_LENGTH(TRIM(atributo)) > 0),
    CONSTRAINT chk_afirmacion_estado_evidencia CHECK (
        estado_evidencia IN (
            'Confirmado por el cliente',
            'Declarado por el profesional',
            'Corroborado por fuentes independientes',
            'Reportado por tercero',
            'Sugerido por PREVERIX',
            'Pendiente o en conflicto',
            'Validado por el usuario'
        )
    ),
    CONSTRAINT chk_afirmacion_vigencia CHECK (
        vigencia IN (
            'vigente con evidencia',
            'vigencia pendiente',
            'histórico'
        )
    ),
    CONSTRAINT chk_afirmacion_version CHECK (version >= 1),
    CONSTRAINT chk_afirmacion_es_historico CHECK (es_historico IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER $$
CREATE TRIGGER trg_afirmacion_inmutable
BEFORE UPDATE ON afirmacion
FOR EACH ROW
BEGIN
    IF NEW.valor <> OLD.valor
       OR NEW.version <> OLD.version
       OR NEW.fuente_id <> OLD.fuente_id
       OR NEW.atributo <> OLD.atributo
       OR NEW.sujeto_tipo <> OLD.sujeto_tipo
       OR NEW.sujeto_id <> OLD.sujeto_id
       OR NEW.expediente_id <> OLD.expediente_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'INV-6: No se permite actualizar el valor ni la identidad de una afirmacion; inserte una nueva version.';
    END IF;
END$$
DELIMITER ;

-- ----------------------------------------------------------------------------
-- 9. CELDA_MATRIZ
-- ----------------------------------------------------------------------------
CREATE TABLE celda_matriz (
    id INT AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT NOT NULL,
    familia ENUM('Compras', 'Contratos', 'Tecnico', 'Logistica') NOT NULL,
    nivel ENUM('Gerencia', 'Jefatura', 'Operativo') NOT NULL,
    aplica TINYINT(1) NOT NULL DEFAULT 1,
    prioridad ENUM('Alta', 'Media', 'Baja') NOT NULL DEFAULT 'Media',
    estado_investigacion ENUM('Sin_iniciar', 'En_progreso', 'Cubierta', 'Vacia_declarada') NOT NULL DEFAULT 'Sin_iniciar',
    CONSTRAINT uq_celda_matriz UNIQUE (expediente_id, familia, nivel),
    CONSTRAINT fk_celda_expediente
        FOREIGN KEY (expediente_id) REFERENCES expediente(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_celda_aplica CHECK (aplica IN (0, 1)),
    CONSTRAINT chk_celda_familia CHECK (familia IN ('Compras', 'Contratos', 'Tecnico', 'Logistica')),
    CONSTRAINT chk_celda_nivel CHECK (nivel IN ('Gerencia', 'Jefatura', 'Operativo')),
    CONSTRAINT chk_celda_prioridad CHECK (prioridad IN ('Alta', 'Media', 'Baja')),
    CONSTRAINT chk_celda_estado_inv CHECK (estado_investigacion IN ('Sin_iniciar', 'En_progreso', 'Cubierta', 'Vacia_declarada'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. ACCION
-- ----------------------------------------------------------------------------
CREATE TABLE accion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    expediente_id INT NOT NULL,
    celda_id INT NULL DEFAULT NULL,
    descripcion TEXT NOT NULL,
    responsable VARCHAR(255) NULL DEFAULT NULL,
    fecha_objetivo DATE NULL DEFAULT NULL,
    canal VARCHAR(500) NULL DEFAULT NULL,
    estado ENUM('Pendiente', 'En_progreso', 'Completada', 'Bloqueada', 'Cancelada') NOT NULL DEFAULT 'Pendiente',
    CONSTRAINT fk_accion_expediente
        FOREIGN KEY (expediente_id) REFERENCES expediente(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_accion_celda
        FOREIGN KEY (celda_id) REFERENCES celda_matriz(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_accion_descripcion CHECK (CHAR_LENGTH(TRIM(descripcion)) > 0),
    CONSTRAINT chk_accion_estado CHECK (estado IN ('Pendiente', 'En_progreso', 'Completada', 'Bloqueada', 'Cancelada'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. DESCARTES
--   - Registra afirmaciones rechazadas por reglas de validación (regla_vr).
--   - fuente_id admite NULL para poder registrar rechazos por ausencia de fuente.
-- ----------------------------------------------------------------------------
CREATE TABLE descartes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fuente_id INT NULL DEFAULT NULL,
    sujeto VARCHAR(255) NOT NULL,
    atributo VARCHAR(150) NOT NULL,
    valor TEXT NULL,
    regla_vr VARCHAR(50) NOT NULL,
    motivo TEXT NOT NULL,
    fecha_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_descartes_fuente
        FOREIGN KEY (fuente_id) REFERENCES fuente(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_descartes_sujeto CHECK (CHAR_LENGTH(TRIM(sujeto)) > 0),
    CONSTRAINT chk_descartes_atributo CHECK (CHAR_LENGTH(TRIM(atributo)) > 0),
    CONSTRAINT chk_descartes_regla_vr CHECK (CHAR_LENGTH(TRIM(regla_vr)) > 0),
    CONSTRAINT chk_descartes_motivo CHECK (CHAR_LENGTH(TRIM(motivo)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. INFORMES
--   - Almacena los resúmenes ejecutivos generados por el flujo n8n.
-- ----------------------------------------------------------------------------
CREATE TABLE informes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    resumen TEXT NOT NULL,
    total_vacios INT NOT NULL DEFAULT 0,
    fecha_generacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_informes_resumen CHECK (CHAR_LENGTH(TRIM(resumen)) > 0),
    CONSTRAINT chk_informes_total_vacios CHECK (total_vacios >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
