# SPEC-031 · Revisión 2 · Tutor local

Codex · Revisión retrospectiva de la PR #74 sobre el cambio integrado (`git diff 88b1000^1 88b1000`). Referencias de [especificación](../specs/SPEC-031.md) y [revisión 1](031-review-1.md).

## Contratos, permisos y persistencia

TutorProviderSelector conserva el proveedor offline por defecto y en producción. LoopbackEndpoint restringe el destino a IP local literal. El adaptador utiliza las puertas de circuito y concurrencia existentes, sin cambiar el esquema ni conceder permisos sobre perfiles.

## Regresiones e integración

389c3e5 rechaza nombres con cloud y respuestas con remote_model o remote_host. Descartar una respuesta remota no impide un reenvío previo por el servidor local. Mantener Ollama aislado y usar solo datos sintéticos.

## Cobertura y comprobaciones pendientes

testRejectsNonLocalUrls y testTimeoutsOpenThePersistentCircuitAndAProbeClosesIt. Verificar en PostgreSQL la apertura y recuperación del circuito y la respuesta offline cuando se deniega el permiso de ejecución.

## Evidencia y dictamen

`git diff --check 88b1000^1 88b1000` terminó con código 0. En `512783e` faltó PHP para la batería completa y siete archivos de pruebas del frontend no cargaron TypeScript. Véase el [registro de ejecución](043-review-1.md). La revisión estática queda documentada. La validación funcional y `checks` siguen pendientes.
