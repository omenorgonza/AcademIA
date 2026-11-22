# Propuesta de futuro — Kudos Rewards (módulo opcional)

**Estado: idea registrada, no implementada.** Módulo separado y configurable por cada familia, inspirado conceptualmente en sistemas de objetivos/puntos como Xbox Rewards. No tiene dependencia obligatoria del núcleo educativo.

## Objetivo
Permitir que un menor gane puntos de **formación** (ejercicios, constancia, objetivos de aprendizaje) y de **comportamiento** (acciones definidas por el tutor responsable), y que proponga canjes de metas familiares (paga semanal, regalo como un teléfono u otros premios).

## Modelo propuesto
- `kudos_ledger`: eventos de puntos inmutables, categoría `learning` o `behaviour`, motivo, responsable, estado confirmado/revertido, referencias de procedencia y marca de tiempo.
- `reward_goal`: meta familiar, descripción, coste o combinación de mínimos por categoría, tope, fecha de vigencia, disponibilidad y reglas opcionales.
- `reward_redemption`: solicitud de canje, comprobación de saldo en transacción, aprobación parental, rechazo o reversión y entrega separada de la plataforma.
- `reward_policy`: configurable por familia (activar/desactivar, reglas de puntos, topes diarios/semanales, decaimiento opcional, revisión, visibilidad y categorías).
- Saldo de puntos calculado desde ledger; nunca tomar saldos o roles desde el navegador.
- Ejemplos ilustrativos **no finales**: «paga semanal: 100 Kudos de formación» y «móvil: 800 formación + 200 comportamiento»; las cifras se deciden por cada familia y nunca se imponen globalmente.

## Reglas de seguridad y bienestar infantil
1. Módulo **opt-in** administrado por el tutor: los alumnos pueden ver metas y solicitar canjes, pero no crear premios económicos, aprobarlos ni manipular puntos.
2. No usar algoritmos opacos para inferir conducta ni evaluar emocionalmente a menores; puntos de comportamiento otorgados/revisados por adultos con criterios transparentes.
3. No restar recompensas esenciales o derechos básicos por puntos; la educación y las necesidades no se condicionan a un marcador.
4. Poder corregir errores con evento de compensación, sin borrar trazabilidad.
5. Limitar acceso entre familias/hermanos; minimizar y caducar datos de comportamiento, facilitar exportación/eliminación según requisitos de privacidad.
6. El canje nunca genera un pago ni una compra automática. La concesión de paga o regalos queda fuera de AcademIA y requiere aprobación adulta explícita.
7. Evitar diseños de presión, rachas punitivas, competencia entre menores o manipulación de conducta.

## Pruebas y decisiones pendientes
- Tests de concurrencia (doble canje), saldo insuficiente, roles, revocación de puntos, reversión y permisos parentales.
- E2E React→API→DB, fixturas ficticias y tercera revisión cuando corresponda.
- Definir qué acciones generan Kudos, si se permiten conversiones entre categorías, quién aprueba puntos de conducta, si hay caducidad, límites de recompensas y tratamiento de datos.

**Priorización:** diseñar el contrato modular tras validar la V1 educativa; no retrasar funciones de aprendizaje por este módulo.
