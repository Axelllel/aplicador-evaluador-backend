<?php

/**
 * Archivo: examenes.php
 * Módulo: lang/es
 * Descripción: Textos de las páginas de exámenes y de apartados: formulario de alta, opciones de configuración
 *              y avance de la ponderación (Manual COD-WEB, secciones 6.17 y 6.18).
 * Autor: Leonardo Ballestero López
 * Creado: 06/11/2026
 * Modificado: 06/11/2026 · Leonardo Ballestero López · Versión inicial
 */

declare(strict_types=1);

return [
    'titulo' => 'Exámenes',
    'descripcion' => 'Describe tu evaluación, genera sus preguntas con IA y revisa el borrador antes de publicarlo.',

    'nuevo' => [
        'encabezado' => 'Nuevo examen',
        'grupo' => 'Grupo',
        'grupo_vacio' => 'Elige un grupo',
        'sin_grupos' => 'Necesitas al menos un grupo activo para crear un examen.',
        'ir_a_grupos' => 'Ir a Grupos',
        'nombre' => 'Nombre del examen',
        'fecha_apertura' => 'Fecha de apertura',
        'fecha_cierre' => 'Fecha de cierre',
        'orden' => 'Orden de las preguntas',
        'escala' => 'Escala de calificación',
        'plataforma' => 'Plataforma permitida',
        'resultado_visible' => 'Resultado visible para el alumno',
        'ayuda_fechas' => 'El examen solo estará disponible entre la apertura y el cierre. Hora de la Ciudad de México; la apertura no puede estar en el pasado y la ventana dura 30 días como máximo.',
        'ayuda_nombre' => 'Máximo 30 caracteres.',
        'creando' => 'Creando examen…',
    ],

    'errores' => [
        'tope_ponderacion' => 'El total superaría el 100.00 %. La ponderación disponible es :disponible %.',
        'resumen' => 'No se pudo crear el examen. Revisa lo siguiente:',
        'apertura_pasada' => 'La fecha de apertura no puede estar en el pasado.',
        'apertura_antigua' => 'La fecha de apertura debe ser posterior al año :anio.',
        'duracion_excesiva' => 'La ventana del examen no puede durar más de :dias días.',
        'nombre_repetido' => 'Ya tienes un examen con ese nombre en este grupo.',
    ],

    'opciones' => [
        'orden' => [
            'aleatorio' => 'Aleatorio',
            'fijo' => 'Fijo',
        ],
        'escala' => [
            '0-10' => 'De 0 a 10',
            '0-100' => 'De 0 a 100',
        ],
        'plataforma' => [
            'web' => 'Web',
            'movil' => 'Móvil',
            'ambas' => 'Web y móvil',
        ],
        'resultado_visible' => [
            'oculto' => 'Oculto',
            'aproximado' => 'Aproximado',
            'final' => 'Final',
        ],
    ],

    'apartados' => [
        'titulo' => 'Preguntas: :examen',
        'descripcion' => 'Grupo :grupo · Apertura :apertura · Cierre :cierre',
        'volver' => 'Volver a Exámenes',
        'publicado_aviso' => 'Este examen ya está publicado y no se puede modificar.',
        'ponderacion' => 'Ponderación asignada',
        'ponderacion_valor' => ':total de 100 %',
        'ponderacion_ayuda' => 'Para publicar, las ponderaciones de todas las preguntas deben sumar exactamente 100 %.',
        'editar_ponderacion' => 'Ponderación de :pregunta en porcentaje',
        'guardar_ponderacion' => 'Guardar ponderación',
        'lista' => 'Preguntas del examen',
        'sin_apartados' => 'Este examen aún no tiene preguntas. Elige una del banco para comenzar.',
        'sin_preguntas' => 'Sin preguntas asignadas.',
        'avance' => ':usadas de :cantidad preguntas',
        'tiempo' => ':segundos s',
        'tabla' => [
            'titulo' => 'Preguntas del examen',
            'columnas' => [
                'pregunta' => 'Pregunta',
                'tiempo' => 'Tiempo',
                'ponderacion' => 'Ponderación',
            ],
        ],
        'nuevo' => [
            'encabezado' => 'Nuevo apartado',
            'tipo' => 'Tipo de pregunta',
            'tipo_vacio' => 'Elige un tipo',
            'cantidad' => 'Cantidad de preguntas',
        ],
        'asignar' => [
            'encabezado' => 'Agregar una pregunta',
            'apartado' => 'Apartado',
            'apartado_vacio' => 'Elige un apartado',
            'pregunta' => 'Pregunta del banco',
            'pregunta_vacia' => 'Elige una pregunta',
            'tiempo' => 'Tiempo en segundos',
            'ponderacion' => 'Ponderación (%)',
            'ayuda' => 'La pregunta debe ser del mismo tipo que el apartado.',
            'sin_espacio' => 'Todos los apartados ya tienen sus preguntas, o aún no hay apartados.',
            'sin_preguntas' => 'No hay preguntas disponibles en tu banco. Agrégalas en Banco de preguntas.',
        ],
        'opcion_apartado' => ':tipo · :usadas de :cantidad',
        'opcion_pregunta' => '[:tipo] :enunciado',
    ],
    'composicion' => [
        'etiqueta' => 'CONSTRUYE TU EVALUACIÓN',
        'ayuda' => 'Elige una pregunta, indica su tiempo y asigna la ponderación. La organización por tipo es automática.',
        'filtro' => 'Filtrar preguntas por tipo',
        'tipo_automatico' => 'El tipo se detecta a partir de la pregunta elegida.',
        'nota' => 'La pregunta se añadirá al examen con el valor que indiques.',
        'agregar' => 'Agregar al examen',
        'cantidad' => '{1} :count pregunta|[2,*] :count preguntas',
        'completa' => 'La ponderación está completa: 100 %. Ya puedes revisar y publicar.',
        'completa_previa' => 'Al guardar esta pregunta completarás el 100 %.',
        'sin_tipo' => 'No hay preguntas disponibles de este tipo. Elige otro tipo o agrega una en el banco.',
        'falta' => 'Falta asignar :valor % para completar el examen.',
        'exceso' => 'El total excede el límite por :valor %.',
        'sanear' => 'Puedes reducir las ponderaciones en varios pasos hasta llegar al 100.00 %.',
        'solo_reduccion' => 'El borrador supera el 100.00 %. Para guardar esta pregunta, reduce su ponderación actual de :valor %.',
        'ya_minima' => 'Esta pregunta ya tiene el mínimo de 0.01 %. Reduce la ponderación de otra pregunta.',
        'reduccion_previa' => 'Puedes guardar esta reducción. Aún quedarán :valor % por ajustar.',
        'total_previo' => 'Al guardar, el total será de :valor %.',
        'total_invalido' => 'Con este valor, el total sería de :valor %.',
        'disponible' => 'Puedes asignar hasta :valor % a esta pregunta.',
        'sin_saldo' => 'Reduce una ponderación guardada para liberar porcentaje.',
        'formato' => 'Introduce un porcentaje mayor que cero con un máximo de dos decimales.',
    ],

];
