<?php
// Envío de los avisos de la web a info@ por el relay SMTP de Google Workspace.
// Se copia a <home del hosting>/domains/intellihelp.tech/ith_web_config/correo.php
// (carpeta 700 y archivo 600, al lado de crm.php) y se completa. La lee
// TEMPLATE-NICO/api/_correo.php. Sin este archivo la web usa mail() del hosting.
// Este modelo no lleva secretos: la clave de aplicación NUNCA va a git.
return [
    // Casilla real del dominio (no un grupo: Google firma con DKIM solo lo que
    // sale de un usuario). Las respuestas van a quien completó el formulario.
    'remitente' => '',
    'smtp' => [
        'host'    => 'smtp-relay.gmail.com',
        'puerto'  => 587,
        'usuario' => '',   // la misma casilla del remitente
        'clave'   => '',   // contraseña de aplicación de esa casilla
    ],
];
