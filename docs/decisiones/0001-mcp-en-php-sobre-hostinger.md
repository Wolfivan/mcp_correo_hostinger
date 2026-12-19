# 0001 · Servidor MCP remoto en PHP sobre Hostinger Business

Fecha: 2026-12-19 · Estado: aceptada

## Contexto
Claude necesita leer el buzón comercial, crear borradores y enviar correos con aprobación.
El hosting disponible es Hostinger Business (PHP, sin Docker ni VPS).

## Decisión
Servidor MCP remoto en PHP 8, transporte Streamable HTTP en su forma mínima
(cada POST = un mensaje JSON-RPC con respuesta JSON; sin SSE), publicado en un subdominio.
No es MVC: es una capa HTTP delgada (`TransporteHttp`), un núcleo de protocolo (`Servidor`)
y herramientas independientes que hablan con el buzón a través de `BuzonInterface`.

## Consecuencias
- Funciona desde claude.ai web, escritorio y móvil sin depender del PC de nadie.
- Defensas en capas: ruta secreta, filtro de IP de Anthropic, validación de origen, límites de tamaño.
- OAuth se agrega antes de habilitar el envío (fase 4).
