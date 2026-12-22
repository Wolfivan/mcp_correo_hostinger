<?php

declare(strict_types=1);

namespace McpCorreo\Herramientas;

use McpCorreo\Buzon\Borrador;
use McpCorreo\Envios\ColaEnvios;
use McpCorreo\Envios\EnvioRechazado;
use McpCorreo\Plantillas\Plantillas;

/** Pone un correo en la cola de aprobación. Claude no puede aprobarlo ni enviarlo. */
final class SolicitarEnvio implements Herramienta
{
    public function __construct(
        private readonly ColaEnvios $cola,
        private readonly Plantillas $plantillas,
        private readonly \Closure $reloj,
    ) {
    }

    public function nombre(): string
    {
        return 'solicitar_envio';
    }

    public function descripcion(): string
    {
        return 'Pide enviar un correo a un destinatario. El correo queda pendiente hasta que una persona lo apruebe '
            . 'en el panel de aprobación; luego sale respetando los límites diarios. Usa "cuerpo" para texto libre, '
            . 'o "plantilla" con sus "variables" (ver listar_plantillas). No uses ambos.';
    }

    public function esquemaEntrada(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'para' => ['type' => 'string', 'format' => 'email'],
                'remitente' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 80,
                    'description' => 'Nombre que verá el destinatario como remitente (ej. "Vitta Minds · Equipo comercial"). Si no se indica, se usa el de la configuración.'],
                'asunto' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                'cuerpo' => ['type' => 'string', 'maxLength' => 20000, 'description' => 'Texto plano, si no usas plantilla'],
                'plantilla' => ['type' => 'string', 'description' => 'Nombre de la plantilla'],
                'variables' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
            ],
            'required' => ['para', 'asunto'],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(array $argumentos): string
    {
        $para = Validacion::destinatarios($argumentos, 'para', 1);
        $asunto = Validacion::textoUnaLinea($argumentos, 'asunto', 200);
        $remitente = isset($argumentos['remitente']) ? Validacion::textoUnaLinea($argumentos, 'remitente', 80) : null;
        $usaPlantilla = isset($argumentos['plantilla']);
        if ($usaPlantilla === isset($argumentos['cuerpo'])) {
            throw new ArgumentoInvalido('Indica "cuerpo" o "plantilla", uno de los dos.');
        }

        if ($usaPlantilla) {
            $variables = $argumentos['variables'] ?? [];
            if (!is_array($variables) || ($variables !== [] && array_is_list($variables)) || !is_string($argumentos['plantilla'])) {
                throw new ArgumentoInvalido('"variables" debe ser un objeto con textos.');
            }
            $r = $this->plantillas->renderizar($argumentos['plantilla'], $variables);
            $borrador = new Borrador($para, $asunto, $r['texto'], $r['html'], $remitente);
            $plantilla = $argumentos['plantilla'];
        } else {
            $borrador = new Borrador($para, $asunto, Validacion::textoLargo($argumentos, 'cuerpo', 20000), null, $remitente);
            $plantilla = null;
        }

        try {
            $id = $this->cola->solicitar($borrador, $plantilla, 'claude', ($this->reloj)());
        } catch (EnvioRechazado $e) {
            throw new ArgumentoInvalido($e->getMessage());
        }

        return "Solicitud #{$id} creada para {$para[0]}. Queda pendiente: una persona debe aprobarla en el panel antes de que salga.";
    }
}
