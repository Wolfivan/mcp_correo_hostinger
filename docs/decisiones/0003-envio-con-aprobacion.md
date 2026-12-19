# 0003 · Envío con aprobación humana, no envío directo

Fecha: 2026-12-19 · Estado: aceptada

## Contexto

El conector va a escribir a empresas que no conocen a Vitta Minds. Un correo enviado no se puede deshacer, y
un buzón nuevo pierde reputación muy rápido si salen muchos correos o llegan quejas. Además, el contenido de los
correos que Claude lee puede traer instrucciones escondidas (inyección de prompts).

## Decisión

- Claude **no tiene** una herramienta `enviar_correo`. Solo `solicitar_envio`, que deja el correo pendiente.
- Una persona aprueba o rechaza en un panel propio, protegido con usuario y hash de contraseña del `.env`.
- Lo aprobado sale por SMTP dentro de límites por hora y por 24 horas, que se suben poco a poco.
- Un destinatario por envío; cada correo lleva pie legal y un enlace de baja firmado con HMAC.
- Todo queda en un registro en SQLite, fuera de `public_html`.

## Consecuencias

- Aunque un correo leído engañe a Claude, nada sale sin que una persona lo vea.
- Hay que entrar al panel para aprobar; "Aprobar todos" ahorra clics cuando la lista ya se revisó.
- SQLite basta para el volumen previsto (decenas de correos al día) y no necesita servidor de base de datos.
