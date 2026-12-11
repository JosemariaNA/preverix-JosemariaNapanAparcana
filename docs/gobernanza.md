# Gobernanza, Datos Personales y Uso Responsable de IA — PREVERIX PMV

## A. Finalidad y usuarios
PREVERIX es un sistema de inteligencia comercial B2B orientado a recopilar, verificar y estructurar evidencia documental sobre organizaciones objetivo, sus cargos funcionales y sus canales formales de compra (en el PMV, aplicado al ingreso de productos PRFV en Minera Las Bambas S.A.).

- **Usuario objetivo**: responsable o analista comercial B2B que prepara el ingreso de un proveedor ante una cuenta industrial.
- **Decisiones que apoya**: priorizar qué celdas organizacionales investigar (matriz 3×3), distinguir hechos respaldados por fuentes oficiales frente a inferencias o vacíos, y estructurar un plan de acción comercial R01 por canales formales.
- **Lo que no hace**: no garantiza ventas ni adjudicaciones, no contacta personas ni envía correos o mensajes automáticos, y no reemplaza la validación humana ni la homologación formal en el portal del cliente.

## B. Datos personales y cumplimiento (Ley N.° 29733)
En este PMV **no se almacenan datos personales reales**: todas las personas registradas en la tabla `persona` son estrictamente simuladas con prefijo `DEMO-` (`DEMO-PER-01` a `DEMO-PER-08`, `es_simulado = 1`), están vinculadas únicamente a fuentes simuladas (`DEMO-FNT-*`) y la tabla carece de columnas de correo electrónico o teléfono personal. Se tomó esta decisión para evitar tratar información de personas naturales identificables sin base legal durante la etapa académica/PMV.

Si en una fase productiva se decidiera tratar datos de personas reales, la Ley N.° 29733 exigiría cumplir como mínimo con:
- **Finalidad determinada y lícita**: limitar el registro exclusivamente a la gestión comercial B2B declarada, sin reutilización incompatible.
- **Consentimiento o base legal válida**: obtener consentimiento previo, informado, expreso e inequívoco del titular (o acreditar una excepción legal aplicable).
- **Minimización y calidad**: recolectar solo los datos estrictamente necesarios, exactos y actualizados.
- **Seguridad y confidencialidad**: aplicar controles técnicos y organizativos (usuario de BD con privilegios mínimos, cifrado en tránsito HTTPS, protección de credenciales y control de acceso), además del bloqueo automático `VR-9` (`app/verificador.php`) contra correos electrónicos y números de celular.
- **Derechos ARCO, retención y respuesta ante incidentes**: habilitar un procedimiento claro para atender solicitudes de Acceso, Rectificación, Cancelación y Oposición del titular, definir plazos máximos de retención/purga y contar con un protocolo de notificación y rotación de credenciales ante incidentes de seguridad.

## C. Uso responsable de la IA (Ley N.° 31814)
Siguiendo el enfoque de uso responsable, transparencia y supervisión humana de la Ley N.° 31814, PREVERIX separa estrictamente la generación probabilística de las decisiones deterministas y humanas:

- **Dónde interviene la IA**:
  - *Extractor de afirmaciones* (`app/extraer.php` / `app/gemini_client.php`): propone afirmaciones candidatas en JSON a partir de texto pegado por el usuario.
  - *Agente Estratega R01* (`app/agente.php` / `app/agente_cliente.php`): redacta una propuesta de plan de 5 a 8 pasos citando afirmaciones existentes y usando herramientas MCP de solo lectura.
  - *Resumen de informe* (flujo n8n): sintetiza el reporte generado a partir de datos ya auditados.
- **Dónde decide el código determinista (sin IA)**:
  - *Motor verificador* (`app/verificador.php`, reglas `VR-1` a `VR-9`): valida el esquema JSON, exige literalidad en la fuente, etiqueta inferencias como «Sugerido por PREVERIX», asigna estado según `tipo_fuente` y vigencia, bloquea inyecciones detectadas, evita duplicados, registra descartes y bloquea correos electrónicos o celulares (`VR-9`).
  - *Motor auditor* (`app/auditor.php`): clasifica la matriz 3×3 y declara los vacíos con la frase obligatoria de cierre.
  - *Validador del Plan R01* (`app/validador_plan.php`): rechaza planes fuera de 5–8 pasos, sin citas o que mezclen pertinencia y confianza.
- **Dónde decide la persona**:
  - Selecciona y registra fuentes reales en P4 (`afirmaciones.php`), resuelve conflictos de evidencia o valida datos manualmente, aprueba o rechaza la propuesta del Plan R01 en P7 y ejecuta las gestiones comerciales reales.

## D. Matriz de riesgos y controles implementados

| Riesgo | Probabilidad | Impacto | Control implementado en el código |
|---|---|---|---|
| **Alucinación de la IA** (cargos o hechos inventados) | Alta | Alto | `vr2_validar_literalidad` descarta citas inexistentes en la fuente; `vr3_evaluar_inferencia` fuerza «Sugerido por PREVERIX» en inferencias o títulos no literales; `validar_plan_r01` exige `afirmaciones_citadas` en cada paso. |
| **Dato desactualizado** | Media | Medio | Doble fecha (`fecha_dato` y `fecha_consulta`), vigencia automática `vigencia pendiente` cuando falta `fecha_dato` o supera 365 días (`vr4_asignar_estado_y_vigencia` y `calcularVigenciaExtraccion`), e historial versionado (`version`, `es_historico`). |
| **Inyección de instrucciones (Prompt Injection)** | Media | Alto | Aislamiento en `instrucciones_detectadas` + `advertencia_injection`, descarte por `vr6_filtrar_instruccion_incrustada`, tope de estado por `tipo_fuente` (`vr4`) y validación estricta en `validar_plan_r01`. |
| **Sesgo hacia cargos con más presencia pública** | Alta | Medio | El auditor (`app/auditor.php`) evalúa todas las celdas aplicables de la matriz 3×3, declara explícitamente vacíos (`Sin evidencia`, `Solo sugerida`, `Evidencia parcial`) y emite la advertencia obligatoria de cierre (`AUDITOR_MENSAJE_SIN_VACIOS`). |
| **Dependencia del proveedor de IA (Gemini)** | Media | Medio | La verificación (`verificador.php`), auditoría (`auditor.php`), registro manual (`afirmaciones.php`) y lectura MCP (`mcp/servidor.py`) funcionan sin IA; además `app/config.php` maneja fallos sin exponer credenciales ni rutas. |

## E. Límites conocidos del PMV
1. **Sin búsqueda web ni extracción automática**: el analista debe recopilar y pegar manualmente los textos fuente en P5 o registrarlos en P4.
2. **Sin envío de comunicaciones**: no envía correos electrónicos, mensajes de WhatsApp ni formularios en portales de proveedores.
3. **Alcance de un expediente principal y un solo rol operativo**: el PMV no implementa gestión multi-empresa aislada por usuario ni autenticación multi-inquilino completa.
4. **Componentes híbridos en despliegue gratuito**: en el hosting InfinityFree solo corre la aplicación web PHP/MySQL; el servidor MCP Python y el flujo de n8n permanecen ejecutándose de forma local.
