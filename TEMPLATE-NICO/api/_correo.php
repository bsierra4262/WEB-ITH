<?php
/**
 * Envío de los avisos de la web a info@ (api/contact.php y api/agenda.php).
 *
 * Biblioteca: no responde por HTTP (si se la pide directo devuelve 404, y
 * además .htaccess niega todo /api/ salvo contact, agenda y busquedas).
 *
 * - Con configuración, sale por el relay SMTP de Google Workspace
 *   (smtp-relay.gmail.com:587): EHLO → STARTTLS (verificando el certificado)
 *   → EHLO → AUTH LOGIN → MAIL FROM / RCPT TO / DATA → QUIT. El remitente es
 *   una casilla real del dominio (no un grupo): así Google firma el mail con
 *   DKIM y no cae en spam. Reply-To es quien completó el formulario.
 * - Sin configuración (en local o si falta el archivo), usa mail() del
 *   hosting, como antes.
 * - Configuración fuera del webroot, en este orden: variable ITH_CORREO_CONFIG,
 *   <home>/ith_web_config/correo.php (al lado de crm.php) y
 *   ../config/correo.local.php (ignorado por git). Modelo:
 *   config/correo.example.php. Lleva la clave de aplicación: nunca se copia a
 *   esta carpeta, y un error nunca la muestra.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

/** Segundos de espera de la conexión y de cada lectura. */
const SMTP_TIMEOUT = 15;

/** Conexión real. Las pruebas la reemplazan por un objeto con los mismos tres métodos. */
final class SmtpSocket
{
    /** @var resource */
    private $fp;

    public function __construct(string $host, int $puerto)
    {
        $contexto = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true]]);
        $fp = @stream_socket_client("tcp://$host:$puerto", $errno, $errstr, SMTP_TIMEOUT, STREAM_CLIENT_CONNECT, $contexto);
        if ($fp === false) {
            throw new RuntimeException("SMTP: no se pudo conectar a $host:$puerto ($errstr)");
        }
        stream_set_timeout($fp, SMTP_TIMEOUT);
        $this->fp = $fp;
    }

    /** Una línea del servidor, o null si cerró la conexión o venció el tiempo. */
    public function leer_linea(): ?string
    {
        $linea = fgets($this->fp, 4096);
        return $linea === false ? null : $linea;
    }

    public function escribir(string $datos): void
    {
        $total = strlen($datos);
        for ($i = 0; $i < $total;) {
            $n = @fwrite($this->fp, substr($datos, $i));
            if ($n === false || $n === 0) {
                throw new RuntimeException('SMTP: se cortó la conexión al escribir');
            }
            $i += $n;
        }
    }

    /** Sube la conexión a TLS 1.2 o 1.3 verificando el certificado. */
    public function cifrar(): bool
    {
        return @stream_socket_enable_crypto($this->fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) === true;
    }

    public function __destruct()
    {
        if (is_resource($this->fp)) {
            @fclose($this->fp);
        }
    }
}

/** Dirección apta para MAIL FROM / RCPT TO: sin espacios, <>, comillas ni saltos de línea. */
function smtp_direccion(string $d): string
{
    if (strlen($d) > 254 || !preg_match('/^[A-Za-z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?$/D', $d)) {
        throw new InvalidArgumentException('SMTP: dirección de correo inválida');
    }
    return $d;
}

/**
 * Lee una respuesta completa (puede tener varias líneas «250-…»).
 *
 * @return array{0: int, 1: string[]}
 */
function smtp_respuesta(object $con): array
{
    $lineas = [];
    while (true) {
        $linea = $con->leer_linea();
        if ($linea === null) {
            throw new RuntimeException('SMTP: el servidor cerró la conexión o no contestó');
        }
        $linea = rtrim($linea, "\r\n");
        $lineas[] = $linea;
        if (preg_match('/^(\d{3})(?: |$)/', $linea, $m)) {
            return [(int) $m[1], $lineas];
        }
        if (!preg_match('/^\d{3}-/', $linea)) {
            throw new RuntimeException('SMTP: respuesta ilegible del servidor');
        }
    }
}

/**
 * Manda un comando (o nada, si es null) y exige uno de los códigos esperados. El error lleva
 * el código SMTP como código de la excepción y la línea del servidor sin la clave.
 *
 * @param int[] $esperados
 * @return string[]
 */
function smtp_paso(object $con, ?string $comando, array $esperados, string $clave = ''): array
{
    if ($comando !== null) {
        $con->escribir($comando . "\r\n");
    }
    [$codigo, $lineas] = smtp_respuesta($con);
    if (!in_array($codigo, $esperados, true)) {
        $linea = (string) end($lineas);
        if ($clave !== '') {
            $linea = str_replace([$clave, base64_encode($clave)], '***', $linea);
        }
        throw new RuntimeException('SMTP: ' . mb_substr($linea, 0, 300), $codigo);
    }
    return $lineas;
}

/**
 * Entrega un mensaje MIME ya armado (cabeceras y cuerpo con CRLF). $smtp = host, puerto,
 * usuario y clave. $conexion(host, puerto) devuelve la conexión: las pruebas pasan un
 * servidor simulado; si es null se usa $GLOBALS['_web_smtp_conexion'] o el socket real.
 * Tira RuntimeException (código SMTP, 0 si fue de red) o InvalidArgumentException.
 *
 * @param array{host?: string, puerto?: int|string, usuario?: string, clave?: string} $smtp
 * @param string[] $destinatarios
 */
function smtp_enviar_mensaje(array $smtp, string $de, array $destinatarios, string $mensaje, ?callable $conexion = null): void
{
    $host = (string) ($smtp['host'] ?? '') ?: 'smtp-relay.gmail.com';
    $puerto = (int) ($smtp['puerto'] ?? 0) ?: 587;
    $usuario = trim(str_replace(["\r", "\n", "\0"], '', (string) ($smtp['usuario'] ?? '')));
    $clave = (string) ($smtp['clave'] ?? '');
    if ($usuario === '' || $clave === '') {
        throw new InvalidArgumentException('SMTP: falta el usuario o la clave de aplicación');
    }
    $de = smtp_direccion($de);
    $destinatarios = array_map('smtp_direccion', $destinatarios);
    if ($destinatarios === []) {
        throw new InvalidArgumentException('SMTP: no hay destinatarios');
    }
    if (!str_ends_with($mensaje, "\r\n")) {
        $mensaje .= "\r\n";
    }
    $mensaje = preg_replace('/^\./m', '..', $mensaje) ?? $mensaje; // transparencia de DATA (RFC 5321 4.5.2)

    $conexion ??= $GLOBALS['_web_smtp_conexion'] ?? null;
    $con = $conexion !== null ? $conexion($host, $puerto) : new SmtpSocket($host, $puerto);
    $ehlo = 'EHLO ' . (preg_replace('/[^A-Za-z0-9.-]/', '', substr($de, (int) strrpos($de, '@') + 1)) ?: 'localhost');

    smtp_paso($con, null, [220]);
    $capacidades = smtp_paso($con, $ehlo, [250]);
    if (!preg_grep('/STARTTLS/i', $capacidades)) {
        throw new RuntimeException('SMTP: el servidor no ofrece STARTTLS');
    }
    smtp_paso($con, 'STARTTLS', [220]);
    if (!$con->cifrar()) {
        throw new RuntimeException('SMTP: no se pudo establecer TLS con un certificado válido');
    }
    smtp_paso($con, $ehlo, [250]);
    smtp_paso($con, 'AUTH LOGIN', [334]);
    smtp_paso($con, base64_encode($usuario), [334], $clave);
    smtp_paso($con, base64_encode($clave), [235], $clave);
    smtp_paso($con, "MAIL FROM:<$de>", [250]);
    foreach ($destinatarios as $d) {
        smtp_paso($con, "RCPT TO:<$d>", [250, 251]);
    }
    smtp_paso($con, 'DATA', [354]);
    smtp_paso($con, $mensaje . '.', [250]); // el mensaje termina en CRLF: con «.» + CRLF queda CRLF.CRLF
    try {
        smtp_paso($con, 'QUIT', [221]);
    } catch (RuntimeException) {
        // El mensaje ya se aceptó.
    }
}

/**
 * Configuración del relay, o null si no hay (entonces se usa mail()).
 *
 * @return array{host: string, puerto: int, usuario: string, clave: string, remitente: string}|null
 */
function correo_config(): ?array
{
    $candidatos = array_filter([
        getenv('ITH_CORREO_CONFIG') ?: '',
        dirname(__DIR__, 2) . '/ith_web_config/correo.php',
        dirname(__DIR__, 2) . '/config/correo.local.php',
    ]);
    foreach ($candidatos as $file) {
        if (!@is_file($file) || !@is_readable($file)) {
            continue;
        }
        $cfg = require $file;
        $smtp = is_array($cfg) && is_array($cfg['smtp'] ?? null) ? $cfg['smtp'] : [];
        if (!is_string($smtp['usuario'] ?? null) || $smtp['usuario'] === '' || !is_string($smtp['clave'] ?? null) || $smtp['clave'] === '') {
            error_log('[correo] configuración incompleta: se usa mail()');
            return null;
        }
        return [
            'host' => (string) ($smtp['host'] ?? 'smtp-relay.gmail.com'),
            'puerto' => (int) ($smtp['puerto'] ?? 587),
            'usuario' => $smtp['usuario'],
            'clave' => $smtp['clave'],
            'remitente' => is_string($cfg['remitente'] ?? null) && $cfg['remitente'] !== '' ? $cfg['remitente'] : $smtp['usuario'],
        ];
    }
    return null;
}

/**
 * Manda un aviso en texto plano. Con relay: desde la casilla configurada (con
 * el nombre $deNombre). Sin relay: mail() desde $deRespaldo, como antes.
 * Devuelve false si no salió (el motivo queda en el log, sin la clave).
 */
function correo_enviar_aviso(string $para, string $asunto, string $cuerpo, string $responderA, string $deNombre, string $deRespaldo): bool
{
    $limpio = static fn(string $s): string => trim(str_replace(["\r", "\n", "\0"], '', $s));
    $responderA = $limpio($responderA);
    $nombre = '=?UTF-8?B?' . base64_encode($limpio($deNombre)) . '?=';
    $asuntoMime = '=?UTF-8?B?' . base64_encode($limpio($asunto)) . '?=';
    $cuerpo = str_replace(["\r\n", "\r"], "\n", $cuerpo);
    $cuerpo = str_replace("\n", "\r\n", $cuerpo);

    $cfg = correo_config();
    if ($cfg === null) {
        $cabeceras = [
            'From' => $nombre . ' <' . $deRespaldo . '>',
            'Reply-To' => $responderA,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
            'X-Mailer' => 'intellihelp-web',
        ];
        return @mail($para, $asuntoMime, $cuerpo, $cabeceras, '-f' . $deRespaldo);
    }

    $de = $cfg['remitente'];
    $dominio = substr($de, (int) strrpos($de, '@') + 1);
    $mensaje = implode("\r\n", [
        'From: ' . $nombre . ' <' . $de . '>',
        'To: ' . $para,
        'Reply-To: ' . $responderA,
        'Subject: ' . $asuntoMime,
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $dominio . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'X-Mailer: intellihelp-web',
    ]) . "\r\n\r\n" . chunk_split(base64_encode($cuerpo), 76, "\r\n");

    try {
        smtp_enviar_mensaje($cfg, $de, [$para], $mensaje);
        return true;
    } catch (Throwable $e) {
        error_log('[correo] no se pudo enviar por SMTP: ' . $e->getMessage() . ' (código ' . $e->getCode() . ')');
        return false;
    }
}
