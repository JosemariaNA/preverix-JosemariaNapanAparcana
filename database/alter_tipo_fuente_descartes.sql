-- ============================================================================
-- Enmienda de esquema: campo tipo_fuente en fuente + tabla descartes
-- ============================================================================

USE preverix;

-- 1. Agregar tipo_fuente a la tabla fuente
ALTER TABLE fuente
    ADD COLUMN tipo_fuente ENUM('oficial_cliente', 'declaracion_profesional', 'tercero', 'simulada')
        NOT NULL DEFAULT 'tercero' AFTER dominio_raiz,
    ADD CONSTRAINT chk_fuente_tipo_fuente
        CHECK (tipo_fuente IN ('oficial_cliente', 'declaracion_profesional', 'tercero', 'simulada'));

-- 2. Crear tabla descartes para registrar afirmaciones rechazadas
CREATE TABLE IF NOT EXISTS descartes (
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
