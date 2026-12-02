<?php
/**
 * Pruebas del envío de los avisos de la web (TEMPLATE-NICO/api/_correo.php), sin red:
 * un servidor SMTP simulado contesta cada comando y guarda lo que recibió.
 *
 *   php tools/verificacion/test-correo.php
 */

declare(strict_types=1);

if (!extension_loaded('mbstring')) {
    fwrite(STDERR, "Falta la extensión mbstring de PHP\n");
    exit(2);
}

putenv('ITH_CORREO_CONFIG');
require dirname(__DIR__, 2) . '/TEMPLATE-NICO/api/_correo.php';

$fallas = 0;
$total = 0;

function verificar(bool $condicion, string $nombre): void
{
    global $fallas, $total;
    $total++;
    if (!$condicion) {
        $fallas++;
        echo "  ✗ $nombre\n";
    }
}

/** Servidor SMTP simulado: responde según el comando y anota todo lo que recibe. */
final class SmtpFalso
{
    /** @var string[] */
    public array $comandos = [];
    public string $datos = '';
    public bool $cifrado = false;
    private bool $enDatos = false;
    /** @var string[] */
    private array $pendientes = ["220 smtp-relay.gmail.com ESMTP\r\n"];

    /** @param array<string, string> $fallar prefijo de comando → respuesta de error */
    public function __construct(private bool $starttls = true, private array $fallar = [], private bool $tlsOk = true)
    {
    }

    public function leer_linea(): ?string
    {
        return array_shift($this->pendientes);
    }

    public function escribir(string $texto): void
    {
        if ($this->enDatos) {
            $this->datos .= $texto;
            if (str_ends_with($this->datos, "\r\n.\r\n")) {
                $this->enDatos = false;
                $this->pendientes[] = "250 2.0.0 OK aceptado\r\n";
            }
            return;
        }
        $cmd = rtrim($texto, "\r\n");
        $this->comandos[] = $cmd;
        foreach ($this->fallar as $prefijo => $respuesta) {
            if (str_starts_with($cmd, $prefijo)) {
                $this->pendientes[] = $respuesta . "\r\n";
                return;
            }
        }
        $this->pendientes[] = match (true) {
            str_starts_with($cmd, 'EHLO') => $this->starttls ? "250-smtp-relay.gmail.com\r\n250-STARTTLS\r\n250 AUTH LOGIN\r\n" : "250-smtp-relay.gmail.com\r\n250 AUTH LOGIN\r\n",
            $cmd === 'STARTTLS' => "220 2.0.0 Listo para TLS\r\n",
            $cmd === 'AUTH LOGIN' => "334 VXNlcm5hbWU6\r\n",
            $cmd === base64_encode('casilla@intellihelp.tech') => "334 UGFzc3dvcmQ6\r\n",
            $cmd === base64_encode('clave-secreta') => "235 2.7.0 Aceptado\r\n",
            str_starts_with($cmd, 'MAIL FROM'), str_starts_with($cmd, 'RCPT TO') => "250 2.1.0 OK\r\n",
            $cmd === 'DATA' => "354 Adelante\r\n",
            $cmd === 'QUIT' => "221 2.0.0 Chau\r\n",
            default => "500 5.5.1 Comando desconocido\r\n",
        };
        if ($cmd === 'DATA') {
            $this->enDatos = true;
        }
        // Las respuestas de varias líneas se entregan de a una, como un socket real.
        $this->pendientes = array_merge(...array_map(
            static fn(string $r): array => preg_split('/(?<=\r\n)(?=.)/s', $r) ?: [$r],
            $this->pendientes
        ));
    }

    public function cifrar(): bool
    {
        $this->cifrado = $this->tlsOk;
        return $this->tlsOk;
    }
}

/** Ejecuta $fn y devuelve [mensaje, código] de la excepción, o null si no tiró. */
function error_de(callable $fn): ?array
{
    try {
        $fn();
        return null;
    } catch (Throwable $e) {
        return [$e->getMessage(), $e->getCode()];
    }
}

$smtp = ['host' => 'smtp-relay.gmail.com', 'puerto' => 587, 'usuario' => 'casilla@intellihelp.tech', 'clave' => 'clave-secreta'];

// ---- Diálogo completo ----
$srv = new SmtpFalso();
$mensaje = "From: <casilla@intellihelp.tech>\r\nSubject: x\r\n\r\nHola\r\n.linea con punto\r\nfin\r\n";
smtp_enviar_mensaje($smtp, 'casilla@intellihelp.tech', ['info@intellihelp.tech'], $mensaje, static function (string $h, int $p) use ($srv) {
    verificar($h === 'smtp-relay.gmail.com' && $p === 587, 'se conecta al relay de Google en el 587');
    return $srv;
});
verificar($srv->cifrado, 'sube a TLS antes de autenticarse');
$iStarttls = array_search('STARTTLS', $srv->comandos, true);
$iAuth = array_search('AUTH LOGIN', $srv->comandos, true);
verificar($iStarttls !== false && $iAuth !== false && $iStarttls < $iAuth, 'STARTTLS va antes de AUTH LOGIN');
verificar(in_array('MAIL FROM:<casilla@intellihelp.tech>', $srv->comandos, true), 'el sobre sale desde la casilla');
verificar(in_array('RCPT TO:<info@intellihelp.tech>', $srv->comandos, true), 'llega a info@');
verificar(str_contains($srv->datos, "\r\n..linea con punto\r\n"), 'duplica el punto al inicio de línea (transparencia de DATA)');
verificar(str_ends_with($srv->datos, "fin\r\n.\r\n"), 'termina el mensaje con CRLF.CRLF');
verificar(end($srv->comandos) === 'QUIT', 'cierra con QUIT');

// ---- Errores ----
$e = error_de(fn() => smtp_enviar_mensaje($smtp, 'casilla@intellihelp.tech', ['a@example.com'], $mensaje, fn() => new SmtpFalso(false)));
verificar($e !== null && str_contains($e[0], 'STARTTLS'), 'sin STARTTLS no se manda nada (ni la clave)');
$e = error_de(fn() => smtp_enviar_mensaje($smtp, 'casilla@intellihelp.tech', ['a@example.com'], $mensaje, fn() => new SmtpFalso(true, [], false)));
verificar($e !== null && str_contains($e[0], 'TLS'), 'si el certificado no valida, se corta');
$rechazo = new SmtpFalso(true, [base64_encode('clave-secreta') => '535 5.7.8 clave-secreta no es valida ' . base64_encode('clave-secreta')]);
$e = error_de(fn() => smtp_enviar_mensaje($smtp, 'casilla@intellihelp.tech', ['a@example.com'], $mensaje, fn() => $rechazo));
verificar($e !== null && $e[1] === 535, 'la autenticación rechazada lleva el código SMTP');
verificar($e !== null && !str_contains($e[0], 'clave-secreta') && !str_contains($e[0], base64_encode('clave-secreta')), 'el error nunca muestra la clave');
$e = error_de(fn() => smtp_enviar_mensaje($smtp, "casilla@intellihelp.tech>\r\nRCPT TO:<x@evil.example", ['a@example.com'], $mensaje, fn() => new SmtpFalso()));
verificar($e !== null && $e[0] === 'SMTP: dirección de correo inválida', 'no se pueden inyectar comandos por la dirección');
$e = error_de(fn() => smtp_enviar_mensaje(['clave' => ''] + $smtp, 'casilla@intellihelp.tech', ['a@example.com'], $mensaje, fn() => new SmtpFalso()));
verificar($e !== null && str_contains($e[0], 'clave'), 'sin clave no intenta conectarse');

// ---- correo_enviar_aviso con la configuración ----
$cfgArchivo = tempnam(sys_get_temp_dir(), 'correo');
file_put_contents($cfgArchivo, '<?php return ' . var_export(['remitente' => 'casilla@intellihelp.tech', 'smtp' => $smtp], true) . ';');
putenv('ITH_CORREO_CONFIG=' . $cfgArchivo);
verificar(correo_config()['remitente'] === 'casilla@intellihelp.tech', 'lee la configuración de ITH_CORREO_CONFIG');

$srv = new SmtpFalso();
$GLOBALS['_web_smtp_conexion'] = fn() => $srv;
$cuerpo = "Nueva solicitud de reunión\nEmpresa: Ñandú S.A.\n.punto al inicio";
$ok = correo_enviar_aviso('info@intellihelp.tech', 'Nueva solicitud de reunión — Ñandú S.A.', $cuerpo, "cliente@example.com\r\nBcc: x@evil.example", 'Web Intellihelp', 'no-reply@intellihelp.tech');
verificar($ok, 'con relay configurado, el aviso sale por SMTP');
verificar(in_array('MAIL FROM:<casilla@intellihelp.tech>', $srv->comandos, true) && !in_array('MAIL FROM:<no-reply@intellihelp.tech>', $srv->comandos, true), 'sale desde la casilla real, no desde no-reply@');
verificar(preg_match('/^From: =\?UTF-8\?B\?' . preg_quote(base64_encode('Web Intellihelp'), '/') . '\?= <casilla@intellihelp\.tech>\r$/m', $srv->datos) === 1, 'From con el nombre «Web Intellihelp»');
verificar(preg_match('/^To: info@intellihelp\.tech\r$/m', $srv->datos) === 1, 'el mensaje lleva To: info@');
verificar(preg_match('/^Reply-To: cliente@example\.comBcc: x@evil\.example\r$/m', $srv->datos) === 1 && preg_match('/^Bcc:/m', $srv->datos) === 0, 'Reply-To sin saltos de línea: no se pueden inyectar cabeceras');
verificar(preg_match('/^Subject: =\?UTF-8\?B\?' . preg_quote(base64_encode('Nueva solicitud de reunión — Ñandú S.A.'), '/') . '\?=\r$/m', $srv->datos) === 1, 'asunto codificado en UTF-8');
verificar(preg_match('/^Date: /m', $srv->datos) === 1 && preg_match('/^Message-ID: <[0-9a-f]{32}@intellihelp\.tech>\r$/m', $srv->datos) === 1, 'fecha y Message-ID del dominio');
[$cab, $cuerpoB64] = explode("\r\n\r\n", $srv->datos, 2);
$cuerpoB64 = substr($cuerpoB64, 0, -strlen("\r\n.\r\n"));
verificar(base64_decode(str_replace("\r\n", '', $cuerpoB64), true) === str_replace("\n", "\r\n", $cuerpo), 'el cuerpo llega igual (base64, con CRLF)');

$GLOBALS['_web_smtp_conexion'] = fn() => new SmtpFalso(true, ['RCPT TO' => '550 5.1.1 no existe']);
$log = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
verificar(correo_enviar_aviso('info@intellihelp.tech', 'x', 'y', 'a@example.com', 'Web Intellihelp', 'no-reply@intellihelp.tech') === false, 'si el servidor rechaza, devuelve false (la página avisa el error)');

file_put_contents($cfgArchivo, "<?php return ['smtp' => ['usuario' => 'casilla@intellihelp.tech', 'clave' => '']];");
verificar(correo_config() === null, 'configuración sin clave: se usa mail()');
ini_set('error_log', (string) $log);
unlink($cfgArchivo);
putenv('ITH_CORREO_CONFIG');

echo $fallas === 0 ? "✓ $total pruebas del envío de avisos\n" : "✗ $fallas de $total pruebas fallaron\n";
exit($fallas === 0 ? 0 : 1);
