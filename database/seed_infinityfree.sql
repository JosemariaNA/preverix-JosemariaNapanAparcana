-- ============================================================================
-- PREVERIX PMV — Motor de Inteligencia Comercial B2B
-- Datos semilla (database/seed.sql) para MySQL 8.x / MariaDB 10.4+ (XAMPP)
-- Caso D0: Proveedor PRFV -> Minera Las Bambas S.A. (Ruta R00 -> R01)
--
-- Reglas estrictas aplicadas:
--   * Ninguna persona real entra a la base (100 % simuladas con código DEMO-).
--   * Todo dato no oficial lleva código DEMO- (DEMO-FNT-*, DEMO-PER-*).
--   * Las afirmaciones sobre personas/vínculos simulados apuntan únicamente
--     a fuentes simuladas (id 4, 5, 6).
--   * Cumple INV-1, INV-2, INV-3, INV-4, INV-5, INV-6 e INV-8.
-- ============================================================================

SET NAMES utf8mb4;
SET sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- Nota InfinityFree: usar la BD seleccionada en phpMyAdmin (sin USE preverix).

-- Limpieza idempotente en orden inverso de claves foráneas
DELETE FROM accion;
DELETE FROM celda_matriz;
DELETE FROM afirmacion;
DELETE FROM expediente;
DELETE FROM vinculo;
DELETE FROM fuente;
DELETE FROM persona;
DELETE FROM cargo;
DELETE FROM sede;
DELETE FROM organizacion;

ALTER TABLE accion AUTO_INCREMENT = 1;
ALTER TABLE celda_matriz AUTO_INCREMENT = 1;
ALTER TABLE afirmacion AUTO_INCREMENT = 1;
ALTER TABLE expediente AUTO_INCREMENT = 1;
ALTER TABLE vinculo AUTO_INCREMENT = 1;
ALTER TABLE fuente AUTO_INCREMENT = 1;
ALTER TABLE persona AUTO_INCREMENT = 1;
ALTER TABLE cargo AUTO_INCREMENT = 1;
ALTER TABLE sede AUTO_INCREMENT = 1;
ALTER TABLE organizacion AUTO_INCREMENT = 1;

-- ----------------------------------------------------------------------------
-- 1. ORGANIZACION (1 real — Sección B de D0.pdf)
-- ----------------------------------------------------------------------------
INSERT INTO organizacion (id, razon_social, nombre_comercial, alias_es, alias_en, dominio_oficial) VALUES
(1, 'Minera Las Bambas S.A.', 'Las Bambas', 'Minera Las Bambas', 'Las Bambas Mining Company', 'lasbambas.com');

-- ----------------------------------------------------------------------------
-- 1b. SEDES (2 sedes oficiales de la organización: corporativo y operaciones)
-- ----------------------------------------------------------------------------
INSERT INTO sede (id, organizacion_id, nombre, ciudad, pais, tipo) VALUES
(1, 1, 'Sede Corporativa Lima', 'Lima', 'Perú', 'corporativo'),
(2, 1, 'Unidad Minera Las Bambas — Operaciones Apurímac', 'Challhuahuacho, Cotabambas (Apurímac)', 'Perú', 'operaciones');

-- ----------------------------------------------------------------------------
-- 2. FUENTES (6: 3 oficiales reales + 3 simuladas DEMO-FNT-01..03) — INV-4
-- ----------------------------------------------------------------------------
INSERT INTO fuente (id, url, dominio_raiz, autor, seccion, fecha_consulta, fecha_dato) VALUES
-- 3 fuentes oficiales reales (fecha_consulta = 2026-12-06; fuente 1 con fecha_dato NULL según INV-4)
(1, 'https://www.lasbambas.com/seccion-acerca-de-las-bambas-conociendo-a-las-bambas', 'lasbambas.com', 'Minera Las Bambas S.A.', 'Acerca de Las Bambas — Conociendo a Las Bambas', '2026-12-06', NULL),
(2, 'https://www.lasbambas.com/contactenos', 'lasbambas.com', 'Minera Las Bambas S.A.', 'Contáctenos — Sedes y canales oficiales', '2026-12-06', '2026-06-15'),
(3, 'https://www.lasbambas.com/proveedores-registro-de-proveedores', 'lasbambas.com', 'Minera Las Bambas S.A.', 'Proveedores — Registro oficial de proveedores', '2026-12-06', '2026-09-10'),
-- 3 fuentes simuladas con código DEMO- (para respaldar exclusivamente datos simulados)
(4, 'DEMO-FNT-01://simulado.preverix.local/estructura-compras-contratos', 'demo-fnt-01.preverix.local', 'DEMO-FNT-01 Laboratorio Simulado Compras', 'DEMO-FNT-01 Ficha simulada de abastecimiento y contratos', '2026-12-06', '2026-10-01'),
(5, 'DEMO-FNT-02://simulado.preverix.local/estructura-planta-ingenieria', 'demo-fnt-02.preverix.local', 'DEMO-FNT-02 Laboratorio Simulado Operaciones', 'DEMO-FNT-02 Ficha simulada de ingeniería de planta y mantenimiento', '2026-12-06', '2026-11-12'),
(6, 'DEMO-FNT-03://simulado.preverix.local/archivo-historico-2025', 'demo-fnt-03.preverix.local', 'DEMO-FNT-03 Archivo Simulado Histórico', 'DEMO-FNT-03 Registro simulado de rotaciones y vigencias vencidas', '2026-12-06', '2025-03-15');

-- ----------------------------------------------------------------------------
-- 3. CARGOS (10: cubre las 3 familias y 3 niveles de la matriz D0 + Logística;
--            3 con título en inglés y traducción separada [INV-2];
--            4 cargos [id 4, 6, 9, 10] quedan sin titular asignado en vínculo)
-- ----------------------------------------------------------------------------
INSERT INTO cargo (id, sede_id, titulo_literal, idioma_original, traduccion_es, familia_funcional, nivel) VALUES
(1,  1, 'Supply Chain & Procurement Manager',                         'en', 'Gerente de Cadena de Suministro y Compras',         'Compras',   'Gerencia'),
(2,  1, 'Superintendente de Compras de Bienes e Insumos',             'es', NULL,                                                'Compras',   'Jefatura'),
(3,  1, 'Comprador Senior de Materiales Industriales',                'es', NULL,                                                'Compras',   'Operativo'),
(4,  1, 'Contracts & Vendor Management Head',                         'en', 'Gerente de Contratos y Gestión de Proveedores',     'Contratos', 'Gerencia'),
(5,  1, 'Superintendente de Contratos y Homologación de Proveedores', 'es', NULL,                                                'Contratos', 'Jefatura'),
(6,  1, 'Analista de Administración de Contratos',                    'es', NULL,                                                'Contratos', 'Operativo'),
(7,  2, 'Plant Maintenance & Engineering Manager',                    'en', 'Gerente de Ingeniería y Mantenimiento de Planta',   'Tecnico',   'Gerencia'),
(8,  2, 'Superintendente de Ingeniería de Planta Concentradora',      'es', NULL,                                                'Tecnico',   'Jefatura'),
(9,  2, 'Ingeniero de Confiabilidad y Materiales Anticorrosivos',     'es', NULL,                                                'Tecnico',   'Operativo'),
(10, 2, 'Jefe de Almacenes y Control de Materiales',                  'es', NULL,                                                'Logistica', 'Jefatura');

-- ----------------------------------------------------------------------------
-- 4. PERSONAS (8: TODAS simuladas con código DEMO- y nombres ficticios;
--              id 7 e id 8 sin cargo conocido) — INV-3, INV-8
-- ----------------------------------------------------------------------------
INSERT INTO persona (id, nombre, es_simulado) VALUES
(1, 'DEMO-PER-01 Rolando Ficticio Prueba',     1),
(2, 'DEMO-PER-02 Camila Simulada Ejemplo',     1),
(3, 'DEMO-PER-03 Bruno Sintético Demo',        1),
(4, 'DEMO-PER-04 Valeria Imaginaria Test',     1),
(5, 'DEMO-PER-05 Héctor Maqueta Laboratorio',  1),
(6, 'DEMO-PER-06 Sofía Prototipo Académico',   1),
(7, 'DEMO-PER-07 Darío Hipotético SinCargo',   1),
(8, 'DEMO-PER-08 Elena Supuesta SinCargo',     1);

-- ----------------------------------------------------------------------------
-- 5. VINCULOS (8: 6 con cargo asignado + 2 con cargo_id en NULL) — INV-3
-- ----------------------------------------------------------------------------
INSERT INTO vinculo (id, persona_id, organizacion_id, cargo_id, fecha_inicio, fecha_fin, es_vigente) VALUES
(1, 1, 1, 1,    '2025-02-01', NULL, 1),
(2, 2, 1, 2,    '2025-04-15', NULL, 1),
(3, 3, 1, 3,    '2025-08-01', NULL, 1),
(4, 4, 1, 5,    '2025-06-10', NULL, 1),
(5, 5, 1, 7,    '2024-11-01', NULL, 1),
(6, 6, 1, 8,    '2025-09-01', NULL, 1),
(7, 7, 1, NULL, '2026-01-15', NULL, 1),
(8, 8, 1, NULL, '2026-03-01', NULL, 1);

-- ----------------------------------------------------------------------------
-- 8. EXPEDIENTE (1: ficha Las Bambas + PRFV + ruta R00/R01 + 3 decisiones D0-B)
--    Se inserta antes de afirmacion, celda_matriz y accion por clave foránea.
-- ----------------------------------------------------------------------------
INSERT INTO expediente (id, cliente_id, oferta, ruta, objetivo, sector, profundidad, idiomas, estado_hito) VALUES
(
    1,
    1,
    'Productos en plástico reforzado con fibra de vidrio (PRFV / FRP): rejillas industriales, plataformas estructurales y tuberías anticorrosivas (modo desde cero: nunca le ha vendido al cliente).',
    'R00_R01',
    'R00 «Conocer la organización» (identificar al menos un cargo pertinente o canal oficial con evidencia verificable) -> R01 «Conseguir mi primera cotización» (recibir solicitud formal de cotización RFQ por vía oficial en logística, compras, abastecimiento, contratos, materiales y almacenes).',
    'Mineria',
    'Estandar',
    'es,en',
    'R00_pendiente'
);

-- ----------------------------------------------------------------------------
-- 6. AFIRMACIONES (26 filas >= 25):
--    * Cubre los 7 estados de evidencia y las 3 vigencias (INV-5).
--    * 6 afirmaciones sobre la organización apuntando a las 3 fuentes reales (id 1..3).
--    * 2 afirmaciones con dos versiones: v1 histórica (es_historico=1, vigencia='histórico')
--      y v2 vigente (es_historico=0, vigencia='vigente con evidencia') (INV-6).
--    * Toda afirmación sobre personas/vínculos/titulares simulados apunta
--      EXCLUSIVAMENTE a fuentes simuladas DEMO-FNT-01..03 (id 4..6).
-- ----------------------------------------------------------------------------
INSERT INTO afirmacion (
    id, expediente_id, sujeto_tipo, sujeto_id, atributo, valor,
    fuente_id, estado_evidencia, vigencia, fecha_dato, fecha_consulta, version, es_historico
) VALUES
-- A. Afirmaciones oficiales sobre la organización, sedes y canal oficial (fuentes reales 1, 2, 3)
(1,  1, 'organizacion', 1, 'actividad_principal',
     'Operación minera de cobre a gran escala en el Perú operada por Minera Las Bambas S.A.',
     1, 'Confirmado por el cliente', 'vigente con evidencia', NULL, '2026-12-06', 1, 0),
(2,  1, 'organizacion', 1, 'ubicacion_operativa',
     'Yacimiento ubicado entre las provincias de Cotabambas y Grau, región Apurímac, Perú.',
     1, 'Confirmado por el cliente', 'vigente con evidencia', NULL, '2026-12-06', 1, 0),
(3,  1, 'organizacion', 1, 'sede_y_contacto_oficial',
     'Atención corporativa y canales institucionales centralizados en la sección oficial Contáctenos de lasbambas.com.',
     2, 'Confirmado por el cliente', 'vigente con evidencia', '2026-06-15', '2026-12-06', 1, 0),
(4,  1, 'organizacion', 1, 'canal_registro_proveedores',
     'Canal oficial de inscripción y acreditación comercial para nuevos proveedores en lasbambas.com/proveedores-registro-de-proveedores.',
     3, 'Confirmado por el cliente', 'vigente con evidencia', '2026-09-10', '2026-12-06', 1, 0),
-- Par versionado #1 sobre organizacion (v1 histórica -> v2 vigente) [INV-6]
(5,  1, 'organizacion', 1, 'via_ingreso_comercial',
     'Recepción preliminar de credenciales comerciales vía contacto corporativo general.',
     2, 'Reportado por tercero', 'histórico', '2025-01-20', '2026-06-01', 1, 1),
(6,  1, 'organizacion', 1, 'via_ingreso_comercial',
     'Vía formal obligatoria para nuevos proveedores B2B mediante el portal oficial de Registro de Proveedores antes de participar en procesos RFQ.',
     3, 'Validado por el usuario', 'vigente con evidencia', '2026-09-10', '2026-12-06', 2, 0),
(7,  1, 'sede', 1, 'rol_sede_lima',
     'Sede corporativa en Lima donde operan las áreas administrativas y de gestión corporativa.',
     2, 'Confirmado por el cliente', 'vigente con evidencia', '2026-06-15', '2026-12-06', 1, 0),
(8,  1, 'sede', 2, 'rol_sede_apurimac',
     'Sede de operaciones mineras y planta concentradora en Apurímac donde se emplean materiales industriales anticorrosivos.',
     1, 'Corroborado por fuentes independientes', 'vigente con evidencia', NULL, '2026-12-06', 1, 0),
(9,  1, 'canal', 1, 'portal_proveedores_url',
     'https://www.lasbambas.com/proveedores-registro-de-proveedores habilitado como punto único de registro formal.',
     3, 'Validado por el usuario', 'vigente con evidencia', '2026-09-10', '2026-12-06', 1, 0),
(10, 1, 'canal', 1, 'homologacion_categoria_prfv',
     'Pendiente verificar subcategoría exacta para compuestos PRFV/FRP dentro del catálogo del portal de proveedores.',
     3, 'Pendiente o en conflicto', 'vigencia pendiente', '2025-08-01', '2026-12-06', 1, 0),

-- B. Afirmaciones simuladas sobre cargos y titulares simulados (apuntan SOLO a fuentes simuladas 4, 5, 6)
(11, 1, 'cargo', 1, 'alcance_funcional_simulado',
     'DEMO: Supervisa estrategia de cadena de suministro y lineamientos de compras corporativas.',
     4, 'Corroborado por fuentes independientes', 'vigente con evidencia', '2026-10-01', '2026-12-06', 1, 0),
(12, 1, 'cargo', 2, 'criticidad_matriz_d0',
     'DEMO: Celda Crítica 1 (Compras · Jefatura) con prioridad Alta para habilitar compras de bienes PRFV.',
     4, 'Validado por el usuario', 'vigente con evidencia', '2026-10-01', '2026-12-06', 1, 0),
-- Par versionado #2 sobre cargo (v1 histórica -> v2 vigente, con fuentes simuladas) [INV-6]
(13, 1, 'cargo', 2, 'titular_simulado',
     'DEMO-PER-00 Antiguo Titular Ficticio (reemplazado en escenario de prueba)',
     6, 'Sugerido por PREVERIX', 'histórico', '2025-03-15', '2026-05-10', 1, 1),
(14, 1, 'cargo', 2, 'titular_simulado',
     'DEMO-PER-02 Camila Simulada Ejemplo',
     4, 'Sugerido por PREVERIX', 'vigente con evidencia', '2026-10-01', '2026-12-06', 2, 0),
(15, 1, 'cargo', 3, 'criticidad_matriz_d0',
     'DEMO: Celda Crítica 3 (Compras · Operativo) encargada de emitir solicitudes de cotización RFQ de materiales.',
     4, 'Reportado por tercero', 'vigente con evidencia', '2026-10-01', '2026-12-06', 1, 0),
(16, 1, 'cargo', 5, 'criticidad_matriz_d0',
     'DEMO: Celda Crítica 2 (Contratos · Jefatura) responsable de precalificación documental y acuerdos comerciales.',
     4, 'Declarado por el profesional', 'vigente con evidencia', '2026-10-01', '2026-12-06', 1, 0),
(17, 1, 'cargo', 7, 'interes_tecnico_prfv',
     'DEMO: Evalúa desempeño técnico de rejillas y plataformas PRFV frente a corrosión en planta.',
     5, 'Sugerido por PREVERIX', 'vigente con evidencia', '2026-11-12', '2026-12-06', 1, 0),
(18, 1, 'cargo', 10, 'gestion_almacenes_simulada',
     'DEMO: Dato simulado antiguo sobre catalogación de materiales compuestos en almacén de operaciones.',
     6, 'Pendiente o en conflicto', 'vigencia pendiente', '2025-03-15', '2026-12-06', 1, 0),

-- C. Afirmaciones sobre las 8 personas simuladas DEMO- (apuntan EXCLUSIVAMENTE a fuentes simuladas 4, 5, 6)
(19, 1, 'persona', 1, 'ficha_persona_simulada',
     'DEMO-PER-01 Rolando Ficticio Prueba — perfil simulado vinculado a Supply Chain & Procurement Manager.',
     4, 'Declarado por el profesional', 'vigente con evidencia', '2026-10-01', '2026-12-06', 1, 0),
(20, 1, 'persona', 2, 'ficha_persona_simulada',
     'DEMO-PER-02 Camila Simulada Ejemplo — perfil simulado vinculado a Superintendencia de Compras de Bienes.',
     4, 'Sugerido por PREVERIX', 'vigente con evidencia', '2026-10-01', '2026-12-06', 1, 0),
(21, 1, 'persona', 3, 'ficha_persona_simulada',
     'DEMO-PER-03 Bruno Sintético Demo — comprador senior simulado para pruebas del flujo R00/R01.',
     4, 'Reportado por tercero', 'vigente con evidencia', '2026-10-01', '2026-12-06', 1, 0),
(22, 1, 'persona', 4, 'ficha_persona_simulada',
     'DEMO-PER-04 Valeria Imaginaria Test — superintendente simulada de contratos y homologación.',
     4, 'Sugerido por PREVERIX', 'vigente con evidencia', '2026-10-01', '2026-12-06', 1, 0),
(23, 1, 'persona', 5, 'ficha_persona_simulada',
     'DEMO-PER-05 Héctor Maqueta Laboratorio — registro simulado con más de 365 días para prueba de vigencia pendiente.',
     6, 'Sugerido por PREVERIX', 'vigencia pendiente', '2025-03-15', '2026-12-06', 1, 0),
(24, 1, 'persona', 6, 'ficha_persona_simulada',
     'DEMO-PER-06 Sofía Prototipo Académico — superintendente simulada en ingeniería de planta concentradora.',
     5, 'Declarado por el profesional', 'vigente con evidencia', '2026-11-12', '2026-12-06', 1, 0),
(25, 1, 'persona', 7, 'ficha_persona_sin_cargo',
     'DEMO-PER-07 Darío Hipotético SinCargo — persona simulada vinculada a la organización con cargo_id NULL.',
     6, 'Pendiente o en conflicto', 'vigencia pendiente', '2025-03-15', '2026-12-06', 1, 0),
(26, 1, 'persona', 8, 'ficha_persona_sin_cargo',
     'DEMO-PER-08 Elena Supuesta SinCargo — persona simulada vinculada a la organización sin cargo asignado.',
     5, 'Sugerido por PREVERIX', 'vigente con evidencia', '2026-11-12', '2026-12-06', 1, 0);

-- ----------------------------------------------------------------------------
-- 7. CELDAS DE MATRIZ (9: las 9 combinaciones familia × nivel de la Sección F de D0.pdf)
-- ----------------------------------------------------------------------------
INSERT INTO celda_matriz (id, expediente_id, familia, nivel, aplica, prioridad, estado_investigacion) VALUES
(1, 1, 'Compras',   'Gerencia',  1, 'Media', 'En_progreso'),
(2, 1, 'Compras',   'Jefatura',  1, 'Alta',  'En_progreso'),   -- Crítica 1 en D0.pdf
(3, 1, 'Compras',   'Operativo', 1, 'Alta',  'En_progreso'),   -- Crítica 3 en D0.pdf
(4, 1, 'Contratos', 'Gerencia',  1, 'Media', 'Sin_iniciar'),
(5, 1, 'Contratos', 'Jefatura',  1, 'Alta',  'En_progreso'),   -- Crítica 2 en D0.pdf
(6, 1, 'Contratos', 'Operativo', 1, 'Media', 'Sin_iniciar'),
(7, 1, 'Tecnico',   'Gerencia',  1, 'Baja',  'En_progreso'),
(8, 1, 'Tecnico',   'Jefatura',  1, 'Media', 'En_progreso'),
(9, 1, 'Tecnico',   'Operativo', 0, 'Baja',  'Vacia_declarada'); -- D0.pdf: No aplica en R00 (foco compras)

-- ----------------------------------------------------------------------------
-- 9. ACCIONES (6: hitos del plan R01 en estado pendiente:
--             registro, categoría, interlocutor, presentación, evaluación y solicitud de cotización)
-- ----------------------------------------------------------------------------
INSERT INTO accion (id, expediente_id, celda_id, descripcion, responsable, fecha_objetivo, canal, estado) VALUES
(1, 1, 2, 'Registro: Completar la inscripción documental del proveedor de PRFV en el portal oficial de Registro de Proveedores de Minera Las Bambas.', 'Responsable Comercial B2B', '2026-12-15', 'https://www.lasbambas.com/proveedores-registro-de-proveedores', 'Pendiente'),
(2, 1, 5, 'Categoría: Solicitar la habilitación y homologación en la categoría de materiales compuestos PRFV (rejillas, plataformas y tuberías anticorrosivas).', 'Responsable Comercial B2B', '2026-12-22', 'https://www.lasbambas.com/proveedores-registro-de-proveedores', 'Pendiente'),
(3, 1, 3, 'Interlocutor: Identificar y validar por canal oficial al comprador o especialista de abastecimiento asignado a materiales industriales e insumos de planta.', 'Responsable Comercial B2B', '2027-01-08', 'https://www.lasbambas.com/contactenos', 'Pendiente'),
(4, 1, 7, 'Presentación: Remitir dossier técnico y gestionar presentación formal de soluciones PRFV para ambientes corrosivos ante el área de ingeniería y planta.', 'Responsable Comercial B2B', '2027-01-18', 'https://www.lasbambas.com/proveedores-registro-de-proveedores', 'Pendiente'),
(5, 1, 8, 'Evaluación: Acompañar la evaluación técnica de especificaciones y normativas de resistencia química/mecánica de rejillas y tuberías PRFV en operaciones.', 'Responsable Comercial B2B', '2027-02-02', 'Canal técnico-comercial derivado del portal oficial', 'Pendiente'),
(6, 1, 2, 'Solicitud de cotización: Lograr la invitación formal y recepción de la primera solicitud de cotización (RFQ) oficial para suministro de productos PRFV (Hito R01).', 'Responsable Comercial B2B', '2027-02-20', 'https://www.lasbambas.com/proveedores-registro-de-proveedores', 'Pendiente');
