# Bitácora de Trabajo — Día 6 (Pruebas, Seguridad, Despliegue y Gobernanza)

## 1. Prompts literales utilizados hoy
1. `ejecuta php -v para ver que version de phpunit debo descargar`
2. `puedes verificar ya puse phpunit en la raiz`
3. `Lee app/verificador.php, app/auditor.php y app/validador_plan.php. Necesito implementar pruebas unitarias con PHPUnit (php phpunit.phar tests) usando datos y JSON fijos (SIN llamar a Gemini ni depender de datos externos). Si alguna función requiere conexión PDO obligatoria para lógica pura, sepárala en una función pura testeable y dime qué cambiaste para declararlo como enmienda en la bitácora. Crea estos 3 archivos con nombres de test descriptivos (mínimo 15 pruebas en total)...`
4. `Paso 2. Batería de ataques (tests/ataques/) y Revisión de Seguridad (S1–S6)...` + entrega literal de `ATQ-1.txt` a `ATQ-5.txt`.
5. `Revisa toda la carpeta app/ para asegurar cumplimiento de seguridad OWASP...`
6. `Crea docs/despliegue.md en español documentando...` / `solo usare infintyfree + mcp y 8n locales`
7. Reporte de errores reales en InfinityFree (`#1142 TRIGGER comando denegado`, `#4025 chk_afirmacion_vigencia`, `#1265 Datos truncados`, `DB_NAME` duplicado y HTTP `500` por host truncado / `putenv`).
8. `Paso 4. Gobernanza (docs/gobernanza.md) y Acta de Aceptación (docs/acta-aceptacion.md)... hazlo como si fuera yo y luego lo contrastas`
9. `1. Lee mi archivo docs/gobernanza.md y revísalo sin reescribirlo... 2. Lee docs/D0.pdf, .kiro/steering/reglas-preverix.md, tests/ y docs/seguridad.md, y genera docs/acta-aceptacion.md... 3. Crea docs/bitacora-dia6.md...`

---

## 2. Enmiendas técnicas declaradas (separación de lógica pura para PHPUnit y endurecimiento)
- **`app/verificador.php`**:
  - Se extrajo `vr7_evaluar_idempotencia_en_lista(array $afirmacion, int $fuente_id, array $afirmaciones_activas): array` como función pura equivalente a `vr7_verificar_idempotencia(PDO $pdo, ...)`.
  - Se extrajo `vr8_preparar_registro_descarte(?int $fuente_id, array $afirmacion, string $regla, string $motivo): array` y se hizo que `vr8_registrar_descarte(PDO $pdo, ...)` la invoque antes del `INSERT`.
- **`app/auditor.php`**:
  - Se extrajo `auditar_matriz_desde_datos(array $filasCeldas, array $filasCargos, array $filasPersonas, array $filasAfirmaciones): array` con la lógica pura de clasificación, vacíos y frase de cierre, delegando desde `auditar_matriz(PDO $pdo)`.
- **Resultado PHPUnit**: `php phpunit.phar tests` ejecutó **15 pruebas / 51 aserciones en verde** (`VerificadorTest.php` 8, `AuditorTest.php` 4, `PlanR01Test.php` 3).
- **Endurecimiento OWASP (S2/S6) y compatibilidad InfinityFree**:
  - `app/config.php`: desactivación de `display_errors` en web, `set_exception_handler` genérico, `mensajeErrorBdAmigable()` y lectura directa de `$_ENV` mediante `obtenerVariableEntorno()` (sin depender de `putenv()`).
  - `app/agente.php`, `app/extraer.php`, `app/mapa.php`, `app/reporte_r01.php`: reemplazo de `$e->getMessage()` en pantalla por mensajes genéricos seguros.
  - `.htaccess`: bloqueo HTTP directo a `.env` y `.git` (`<FilesMatch "^\.(env|git)"> Require all denied </FilesMatch>`).

---

## 3. Resultados de la revisión a `docs/gobernanza.md` (sin reescribirlo)
1. **Citas normativas**: No inventa números de artículo de la Ley N.° 29733 ni de la Ley N.° 31814; los principios citados (finalidad, consentimiento/base legal, minimización, seguridad, ARCO y supervisión humana) son consistentes.
2. **Matiz en Sección B (Datos personales)**: Aunque `persona` no tiene columnas de correo/teléfono, en P4 (`afirmaciones.php`) el usuario puede ingresar texto libre en `afirmacion.valor`; conviene recordar que ese control recae en `AfirmacionValidador` (`app/validadores/afirmacion_validador.php`).
3. **Matiz en Sección C (n8n)**: Se menciona la síntesis en n8n como componente existente del diseño; su ejecución en vivo no se probó en la sesión del Día 6 al permanecer local.
4. **Matiz en Sección D (Riesgo "Dato desactualizado")**: `vr4_asignar_estado_y_vigencia` en `app/verificador.php` marca `vigencia pendiente` cuando falta `fecha_dato`, mientras que el cálculo exacto del umbral de 365 días se ejecuta en `calcularVigenciaExtraccion()` dentro de `app/extraer.php`.

---

## 4. Decisiones de despliegue y soluciones aplicadas
- **Arquitectura elegida**: Hosting gratuito PHP/MySQL en **InfinityFree** (`https://preveryx-josemarianapan.gamer.gd/`) para la aplicación web, manteniendo el **servidor MCP Python** (`mcp/servidor.py`) y **n8n** estrictamente **locales**.
- **Base de datos en InfinityFree**:
  - Se generó `database/schema_infinityfree.sql` sin `CREATE DATABASE`, `USE preverix` ni `TRIGGER` (por error `#1142` en InfinityFree) y `database/seed_infinityfree.sql` en UTF-8 sin BOM (corrigiendo los errores `#4025` y `#1265` en `vigencia='histórico'`).
  - Se usó el usuario MySQL dedicado del panel (`if0_43658992`, nunca `root`), manteniendo `database/app_user.sql` (`preverix_app`) para entorno local/VPS.
- **Variables de entorno**: Se corrigió el BOM UTF-8 en `.env`, se corrigió el nombre duplicado en `DB_NAME` y se resolvió el bug visual de VistaPanel usando el host completo desde *MySQL Details*.
