# PREVERIX — Producto, Usuario y Alcance del PMV

## Qué es PREVERIX

PREVERIX es un **Motor de Inteligencia Comercial B2B** diseñado para proveedores que necesitan
abrir mercado en clientes corporativos grandes (mineras, industriales) con los que nunca han
operado. No es un CRM ni un directorio de contactos: es un sistema de trazabilidad de evidencias
que transforma fuentes abiertas en un mapa verificable de cargos, canales y planes de acción.

El sistema cubre dos hitos de la ruta comercial:

| Hito | Código | Definición de éxito |
|------|--------|---------------------|
| Conocer la organización | R00 | Identificar al menos un cargo pertinente o canal oficial con evidencia verificable |
| Conseguir la primera cotización | R01 | Recibir una solicitud de cotización (RFQ) por vía oficial |

**No cuenta como éxito:** cerrar ventas, acumular nombres sin fuente, contactar informalmente.

---

## Caso del PMV (Documento D0)

| Campo | Valor |
|-------|-------|
| Sector / Cliente | Minería · Minera Las Bambas (Perú), corporativo y operaciones |
| Oferta | Productos PRFV (FRP): rejillas, plataformas y tuberías |
| Historial | Nunca le ha vendido (modo «desde cero») |
| Áreas de interés | Logística, compras, abastecimiento, contratos, materiales, almacenes |
| Profundidad | Estándar — mapea sedes, áreas clave y canales oficiales en 6 días |
| Idiomas | Español e inglés |
| Formato de entrega | Reporte estructurado PDF (trazabilidad de evidencias + revisión plan R01) |

---

## Usuario objetivo (Sección A del D0)

El usuario es el **responsable comercial B2B del proveedor PRFV** (productos de fibra de vidrio
reforzada con plástico). Su problema concreto: quiere vender por primera vez a una gran minera
pero desconoce quién especifica el material, quién compra y cuál es el canal formal de ingreso.
Buscar nombres sueltos solo genera listas sin respaldo.

El sistema le entrega:
1. Un mapa de cargos con evidencia y vigencia verificables.
2. Identificación de vacíos críticos en la matriz 3×3 (familia × nivel).
3. Un plan R01 con acciones priorizadas hacia el canal oficial de RFQ.

---

## Los 6 componentes del PMV (Sección C del D0)

### Componente 1 — Ficha expediente
**Versión mínima:** Registro único PHP/MySQL para Minera Las Bambas con oferta PRFV, ruta y 3 decisiones.
**Fuera del alcance:** Múltiples clientes y pagos (regla del reto y tiempo).

### Componente 2 — Base de evidencias
**Versión mínima:** Tablas separadas (`sede`, `cargo`, `persona`, `vinculo`, `afirmacion`, `fuente`) con doble fecha (fecha del dato + fecha de consulta).
**Fuera del alcance:** LinkedIn o correos personales (regla 2.8 y Ley N.° 29733); personas simuladas usan prefijo `DEMO-`.

### Componente 3 — Directorio / mapa
**Versión mínima:** Vista web por sede y familia con cargo, persona, estado, vigencia y fuente.
**Fuera del alcance:** Organigramas complejos o edición masiva (restricción de tiempo del Día 3).

### Componente 4 — Extractor IA
**Versión mínima:** Flujo Gemini con JSON estructurado sobre texto fuente pegado por el usuario.
**Fuera del alcance:** Scraping masivo automático en web/redes (regla del reto y riesgo de Ley 29733).

### Componente 5 — Auditor
**Versión mínima:** Contraste de matriz de 9 celdas contra la base, listando vacíos y vigencias.
**Fuera del alcance:** Búsquedas web automáticas sin control humano (presupuesto y regla del reto).

### Componente 6 — Estratega R01
**Versión mínima:** Agente (MCP solo lectura + n8n) que propone plan R01 y exporta reporte.
**Fuera del alcance:** Envío automático de correos o mensajes (regla del reto y riesgo de contacto).

---

## Qué queda fuera del alcance global

- Múltiples clientes o expedientes simultáneos.
- Cobros, pagos o pasarelas de pago.
- Scraping automático de LinkedIn, redes sociales o correos personales.
- Envío automático de mensajes o correos a contactos.
- Búsquedas web automáticas sin intervención humana.
- Cierre de ventas o gestión de CRM completo.
