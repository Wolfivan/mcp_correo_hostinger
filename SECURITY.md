# Seguridad

## Reportar una vulnerabilidad
No abras un issue público. Usa "Report a vulnerability" en la pestaña Security
de este repositorio (reporte privado de GitHub). Respondemos en máximo 5 días hábiles.

## Reglas para quien contribuya
- Ningún secreto en el código: todo valor sensible se lee de variables de entorno
  (archivo `.env` fuera del repositorio). Copia `.env.example` y llénalo localmente.
- Antes del primer commit: `git config core.hooksPath scripts/hooks` (activa Gitleaks).
- Ningún dato real de correos, contactos o clientes en pruebas, ejemplos ni issues.
  Usa direcciones `@example.com`.
- Si un secreto llega a subirse, se considera comprometido: cámbialo de inmediato.
  Borrarlo del historial no es suficiente.
