<?php

namespace Database\Seeders;

use App\Models\QuickResponse;
use Illuminate\Database\Seeder;

/** Default reply templates available to support agents from day one. */
class QuickResponseSeeder extends Seeder
{
    /** @var list<array{title: string, body: string}> */
    private const RESPONSES = [
        [
            'title' => 'Saludo',
            'body' => 'Hola, gracias por escribir a soporte técnico. Estoy revisando tu caso y te responderé en breve.',
        ],
        [
            'title' => 'Solicitar más datos',
            'body' => 'Para revisar tu caso necesito que me confirmes el equipo, la marca, el modelo y una descripción del problema.',
        ],
        [
            'title' => 'Pedir fotos',
            'body' => '¿Puedes enviarme una foto del equipo y de la etiqueta con el modelo? Así podremos diagnosticar con mayor precisión.',
        ],
        [
            'title' => 'Revisar disponibilidad',
            'body' => 'Estoy verificando la disponibilidad de un técnico para tu zona. En cuanto tenga el horario confirmado te aviso por este mismo chat.',
        ],
        [
            'title' => 'Solicitud registrada',
            'body' => 'Tu solicitud quedó registrada. Un asesor revisará la cotización y te contactará con los siguientes pasos.',
        ],
        [
            'title' => 'Cierre de conversación',
            'body' => 'Gracias por contactarnos. Si necesitas algo más, puedes escribirnos nuevamente y con gusto te ayudamos.',
        ],
    ];

    public function run(): void
    {
        foreach (self::RESPONSES as $index => $response) {
            QuickResponse::query()->updateOrCreate(
                ['title' => $response['title']],
                [
                    'body' => $response['body'],
                    'sort_order' => $index,
                    'is_active' => true,
                ],
            );
        }
    }
}
