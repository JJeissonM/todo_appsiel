<?php

namespace App\FacturacionElectronica\OSEI;

use App\FacturacionElectronica\ResultadoEnvioDocumento;
use App\FacturacionElectronica\Services\InvoiceTotalsService;

use App\FacturacionElectronica\Services\DocumentHeaderService;
use App\Ventas\Services\PrintServices;
use Illuminate\Support\Facades\Log;

class FacturaGeneralOsei
{
    protected $doc_encabezado;
    protected $url_emision;
    protected $invoice_type_code;
    protected $cantidadDecimales;
    protected $tipo_transaccion;

    public $env;

    function __construct($doc_encabezado, $tipo_transaccion)
    {
        $this->doc_encabezado = $doc_encabezado;
        $this->tipo_transaccion = $tipo_transaccion;

        switch ($tipo_transaccion) {
            case 'factura':
                $this->url_emision = config('facturacion_electronica.WSDL');
                $this->invoice_type_code = 'FACTURA_VENTA';
                break;

            case 'nota_credito':
                $this->url_emision = config('facturacion_electronica.url_notas_credito');
                $this->invoice_type_code = 'NOTA_CREDITO';
                break;

            case 'nota_debito':
                $this->url_emision = config('facturacion_electronica.url_notas_debito');
                $this->invoice_type_code = 'NOTA_DEBITO';
                break;

            default:
                break;
        }

        $this->cantidadDecimales = config('facturacion_electronica.cantidadDecimales');
        $this->env = config('facturacion_electronica.fe_ambiente');
    }

    protected function sanitizeJsonText($value)
    {
        if ($value === null) {
            return '';
        }

        $value = (string)$value;

        if (function_exists('mb_check_encoding') && !mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
        } elseif (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
            if ($converted !== false) {
                $value = $converted;
            }
        }

        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $value) ?? preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $value);
        $value = str_replace(["\r\n", "\r", "\n", "\t"], ' ', $value);
        $value = preg_replace('/\s+/u', ' ', $value);

        return trim($value);
    }

    protected function jsonString($value)
    {
        $value = $this->sanitizeJsonText($value);

        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            return $json;
        }

        $json = json_encode(utf8_encode($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            return $json;
        }

        return '""';
    }

    protected function sanitizeLegalName($value)
    {
        $value = $this->sanitizeJsonText($value);

        return PayloadNormalizer::text($value);
    }

    protected function hasInvalidLegalNameCharacters($value)
    {
        $value = $this->sanitizeLegalName($value);

        if ($value === '') {
            return false;
        }

        return preg_match('/^[a-zA-Z0-9\s\-.&";]+$/', $value) !== 1;
    }

    protected function getInvalidLegalNameCharacters($value)
    {
        $value = $this->sanitizeLegalName($value);

        if ($value === '' || preg_match_all('/[^a-zA-Z0-9\s\-.&";]/', $value, $matches) !== 1) {
            return [];
        }

        return array_values(array_unique($matches[0]));
    }

    protected function sanitizeJsonData($value)
    {
        if (is_array($value)) {
            $sanitized = [];
            foreach ($value as $key => $item) {
                $sanitized[$this->sanitizeJsonText($key)] = $this->sanitizeJsonData($item);
            }
            return $sanitized;
        }

        if (is_object($value)) {
            return $this->sanitizeJsonData((array) $value);
        }

        if (is_string($value) || $value === null) {
            return $this->sanitizeJsonText($value);
        }

        return $value;
    }

    protected function jsonData($value, $fallback = '{}')
    {
        $json = json_encode(
            $this->sanitizeJsonData($value),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ($json !== false) {
            return $json;
        }

        return $fallback;
    }

    protected function normalizeDateToDmy($value, $default = '')
    {
        if (empty($value)) {
            return $default;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('d/m/Y');
        }

        $value = trim((string)$value);
        if ($value === '') {
            return $default;
        }

        $formats = ['Y-m-d', 'Y-m-d H:i:s', 'd/m/Y', 'd-m-Y', 'Y/m/d'];
        foreach ($formats as $format) {
            $date = \DateTime::createFromFormat($format, $value);
            if ($date instanceof \DateTime) {
                return $date->format('d/m/Y');
            }
        }

        $timestamp = strtotime($value);
        if ($timestamp !== false) {
            return date('d/m/Y', $timestamp);
        }

        return $default;
    }

    protected function isValidEmail($email)
    {
        $email = \App\FacturacionElectronica\Services\EmailNormalizer::normalize($email);

        return $email != '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    protected function decodeErrorResponseBody($responseBody)
    {
        $decodedBody = json_decode($responseBody, true);
        $errorMessage = '';

        if (is_array($decodedBody)) {
            if (!empty($decodedBody['message'])) {
                $errorMessage = is_array($decodedBody['message']) ? json_encode($decodedBody['message'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $decodedBody['message'];
            } elseif (!empty($decodedBody['error'])) {
                $errorMessage = is_array($decodedBody['error']) ? json_encode($decodedBody['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $decodedBody['error'];
            } elseif (!empty($decodedBody['errors'])) {
                $errorMessage = is_array($decodedBody['errors']) ? json_encode($decodedBody['errors'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $decodedBody['errors'];
            } else {
                $errorMessage = json_encode($decodedBody, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        } else {
            $errorMessage = trim($responseBody);
        }

        // El aviso se renderiza como HTML: nunca insertar paginas de error del proveedor.
        if (preg_match('/<\s*(?:!doctype|html|head|body|iframe|script|style|div|pre|h[1-6])\b/i', $errorMessage)) {
            return 'El servidor OSEI no pudo procesar la solicitud. Intente nuevamente. Si el error persiste, contacte al soporte.';
        }

        return htmlspecialchars($errorMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * HTTP 504: OSEI no obtuvo respuesta de la DIAN a tiempo. Llega como JSON de OSEI
     * (error_code DIAN_NO_DISPONIBLE) o, si la espera se alargó, como la página 504 de
     * nginx; en los dos casos el usuario ve que es intermitencia de la DIAN.
     */
    protected function dianUnavailableMessage($responseBody)
    {
        $body = json_decode($responseBody, true);

        if (is_array($body) && ($body['error_code'] ?? '') === 'DIAN_NO_DISPONIBLE' && !empty($body['message'])) {
            return htmlspecialchars((string)$body['message'], ENT_QUOTES, 'UTF-8');
        }

        $documentos = [
            'factura' => 'la factura',
            'nota_credito' => 'la nota crédito',
            'nota_debito' => 'la nota débito',
        ];

        return 'No podemos generar ' . ($documentos[$this->tipo_transaccion] ?? 'el documento')
            . ' por intermitencia en los servidores de la DIAN. Intente nuevamente en unos minutos.';
    }

    /**
     * OSEI marca con error_type "resolution" los errores de la resolución de
     * facturación (prefijo no asociado al software en la DIAN, número que la DIAN
     * no reconoce...). Se muestran junto con la resolución que tiene Appsiel para
     * que el cliente las compare. Devuelve null si el error es de otro tipo.
     */
    protected function resolutionErrorMessage($responseBody)
    {
        $body = json_decode($responseBody, true);

        if (!is_array($body) || ($body['error_type'] ?? '') !== 'resolution') {
            return null;
        }

        $contenido = '<b>La factura no se envió: hay un problema con la resolución de facturación.</b><br>'
            . htmlspecialchars((string)($body['message'] ?? ''), ENT_QUOTES, 'UTF-8');

        $resolucion = $this->doc_encabezado->resolucion_facturacion();
        if ($resolucion != null) {
            $contenido .= '<br>Resolución configurada en Appsiel: N° ' . htmlspecialchars((string)$resolucion->numero_resolucion, ENT_QUOTES, 'UTF-8')
                . ', prefijo ' . htmlspecialchars((string)$resolucion->prefijo, ENT_QUOTES, 'UTF-8')
                . ', vigente del ' . $this->normalizeDateToDmy($resolucion->fecha_expedicion, '-')
                . ' al ' . $this->normalizeDateToDmy($resolucion->fecha_expiracion, '-')
                . ', consecutivos ' . (int)$resolucion->numero_fact_inicial . ' a ' . (int)$resolucion->numero_fact_final . '.';

            if (!empty($resolucion->fecha_expiracion) && $resolucion->fecha_expiracion < $this->doc_encabezado->fecha) {
                $contenido .= ' Esta resolución ya venció; si la DIAN le otorgó una nueva, regístrela en Appsiel antes de volver a enviar la factura.';
            }
        }

        if (!empty($body['dian']['description'])) {
            $contenido .= '<br><small>Respuesta de la DIAN: ' . htmlspecialchars((string)$body['dian']['description'], ENT_QUOTES, 'UTF-8') . '</small>';
        }

        return $contenido;
    }

    /**
     * OSEI ya había recibido exactamente este JSON y respondió sin el resultado de
     * la DIAN (sólo "ya fue procesada"). Se muestra el último resultado que Appsiel
     * guardó del documento para que el usuario vea por qué lo rechazó la DIAN.
     */
    protected function idempotentResponseMessage(array $respuesta)
    {
        $ultimo = ResultadoEnvioDocumento::where('vtas_doc_encabezado_id', $this->doc_encabezado->id)
            ->orderBy('id', 'desc')
            ->first();

        if ($ultimo != null && !$ultimo->esValidoDian && trim((string)$ultimo->reglasNotificacionDIAN) != '') {
            return $this->avisoReenvioSinCambios()
                . 'Último resultado de la DIAN (' . htmlspecialchars((string)$ultimo->fechaRespuesta, ENT_QUOTES, 'UTF-8') . '):<br>'
                . nl2br(htmlspecialchars((string)$ultimo->reglasNotificacionDIAN, ENT_QUOTES, 'UTF-8'));
        }

        return 'OSEI ya había recibido este mismo documento (registro N° ' . (int)($respuesta['existing_id'] ?? 0) . ') y no devolvió el resultado de la DIAN. '
            . 'Consulte el estado del documento en OSEI o contacte a soporte.';
    }

    protected function avisoReenvioSinCambios()
    {
        return '<b>Este documento ya se había enviado a la DIAN y fue rechazado.</b> '
            . 'Reenviarlo sin cambios devuelve el mismo rechazo: corrija lo que indica la DIAN y vuelva a enviarlo.<br>';
    }

    public function procesar_envio_factura($factura_doc_encabezado)
    {
        $auth_token = config('facturacion_electronica.tokenEmpresa');

        switch ($this->tipo_transaccion) {
            case 'factura':
                $json_doc_electronico_enviado = $this->preparar_cadena_json_factura($auth_token);
                break;

            case 'nota_credito':
                $json_doc_electronico_enviado = $this->preparar_cadena_json_nota_credito($auth_token, $factura_doc_encabezado);
                break;

            case 'nota_debito':
                $json_doc_electronico_enviado = [];
                break;

            default:
                $json_doc_electronico_enviado = [];
                break;
        }

        return $this->enviar_documento_electronico($auth_token, $json_doc_electronico_enviado, $factura_doc_encabezado->get_label_documento());
    }

    public function enviar_documento_electronico($auth_token, $json_doc_electronico_enviado)
    {
        if (isset($json_doc_electronico_enviado['tipo']) && $json_doc_electronico_enviado['tipo'] == 'mensaje_error') {
            return (object)[
                'tipo' => 'mensaje_error',
                'contenido' => $json_doc_electronico_enviado['contenido']
            ];
        }

        if (!is_array($json_doc_electronico_enviado)) {
            $json_doc_electronico_enviado = json_decode($json_doc_electronico_enviado, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return (object)[
                    'tipo' => 'mensaje_error',
                    'contenido' => 'El JSON esta mal formado: ' . json_last_error_msg()
                ];
            }
        }

        $json_doc_electronico_enviado = PayloadNormalizer::normalize($json_doc_electronico_enviado);

        try {
            $client = new \GuzzleHttp\Client(['base_uri' => $this->url_emision]);

            $response = $client->post($this->url_emision, [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'auth-token' => $auth_token,
                ],
                'json' => $json_doc_electronico_enviado,
            ]);

            $responseBody = (string) $response->getBody();

            //Log::info('Cuerpo de respuesta cruda de OSEI: ' . $responseBody);

            $array_respuesta = json_decode($responseBody, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                Log::error('Error al decodificar JSON de OSEI: ' . json_last_error_msg() . ' Cuerpo recibido: ' . $responseBody);
                return (object)[
                    'tipo' => 'mensaje_error',
                    'contenido' => 'Error interno: OSEI envio JSON invalido. Mensaje: ' . json_last_error_msg()
                ];
            }

            if (isset($array_respuesta['is_valid'])) {
                $obj_resultado = new ResultadoEnvioOsei();
                $mensaje = $obj_resultado->almacenar_resultado(
                    $array_respuesta,
                    $json_doc_electronico_enviado,
                    $this->doc_encabezado->id
                );

                // OSEI devuelve el resultado guardado cuando se reenvía el mismo documento sin cambios.
                if (!empty($array_respuesta['idempotent']) && $mensaje->tipo == 'mensaje_error') {
                    $mensaje->contenido = $this->avisoReenvioSinCambios() . $mensaje->contenido;
                }

                return json_decode(json_encode($mensaje));
            }

            if (!empty($array_respuesta['idempotent'])) {
                return (object)[
                    'tipo' => 'mensaje_error',
                    'contenido' => $this->idempotentResponseMessage($array_respuesta)
                ];
            }
        } catch (\GuzzleHttp\Exception\ClientException $e) {
            $statusCode = $e->getResponse() ? $e->getResponse()->getStatusCode() : null;
            $responseBody = $e->getResponse() ? (string) $e->getResponse()->getBody() : 'No response body';
            Log::warning('Error 4xx de OSEI al enviar documento. HTTP ' . $statusCode . '. Respuesta: ' . $responseBody);

            $resolutionError = $this->resolutionErrorMessage($responseBody);
            if ($resolutionError !== null) {
                return (object)[
                    'tipo' => 'mensaje_error',
                    'contenido' => $resolutionError
                ];
            }

            $errorMessage = $this->decodeErrorResponseBody($responseBody);

            if ($errorMessage === '') {
                $errorMessage = 'HTTP ' . $statusCode . ' sin detalle retornado por OSEI.';
            }

            return (object)[
                'tipo' => 'mensaje_error',
                'contenido' => 'Error de Empresa: ' . $errorMessage
            ];
        } catch (\GuzzleHttp\Exception\ServerException $e) {
            $statusCode = $e->getResponse() ? $e->getResponse()->getStatusCode() : null;
            $responseBody = $e->getResponse() ? (string) $e->getResponse()->getBody() : 'No response body';
            Log::error('Error 5xx de OSEI al enviar documento. HTTP ' . $statusCode . '. Respuesta: ' . $responseBody);

            if ($statusCode == 504) {
                return (object)[
                    'tipo' => 'mensaje_error',
                    'contenido' => $this->dianUnavailableMessage($responseBody)
                ];
            }

            $errorMessage = $this->decodeErrorResponseBody($responseBody);
            if ($errorMessage === '') {
                $errorMessage = 'HTTP ' . $statusCode . ' sin detalle retornado por OSEI.';
            }

            return (object)[
                'tipo' => 'mensaje_error',
                'contenido' => 'Error de servidor OSEI: ' . $errorMessage
            ];
        } catch (\GuzzleHttp\Exception\RequestException $e) {
            return (object)[
                'tipo' => 'mensaje_error',
                'contenido' => 'Error de red/peticion: ' . $e->getMessage()
            ];
        } catch (\Exception $e) {
            return (object)[
                'tipo' => 'mensaje_error',
                'contenido' => 'Error inesperado: ' . $e->getMessage() . ' Linea: ' . $e->getLine() . ' Archivo: ' . $e->getFile()
            ];
        }

        if (!isset($array_respuesta['zip_key'], $array_respuesta['CompanyNIT'])) {
            return (object)[
                'tipo' => 'mensaje_error',
                'contenido' => 'La respuesta del servidor no contiene zip_key o CompanyNIT.'
            ];
        }

        $zip_key = $array_respuesta['zip_key'];
        $company_nit = $array_respuesta['CompanyNIT'];
        $mensaje = (object)[
            'tipo' => 'mensaje_error',
            'contenido' => 'Documento recibido por OSEI; el batch continua en proceso de validacion por la DIAN.'
        ];

        $document_env = isset($json_doc_electronico_enviado['invoice']['env'])
            ? $json_doc_electronico_enviado['invoice']['env']
            : (isset($json_doc_electronico_enviado['support_doc']['env']) ? $json_doc_electronico_enviado['support_doc']['env'] : '');

        if ($document_env == 'PRUEBAS') {
            $env = 'testing';
            $endpointGetStatusZip = "https://osei.com.co/api/v1/invoices/get_status_zip/{$zip_key}/{$company_nit}/{$env}";
            try {
                $client = new \GuzzleHttp\Client();
                $response = $client->get($endpointGetStatusZip, [
                    'headers' => [
                        'Content-Type' => 'application/json',
                        'auth-token' => $auth_token,
                    ]
                ]);
                $bodyContent = (string) $response->getBody();
                $response_dian = json_decode($bodyContent, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new \Exception('Error al decodificar JSON: ' . json_last_error_msg());
                }
            } catch (\GuzzleHttp\Exception\RequestException $e) {
                $statusCode = $e->getResponse() ? $e->getResponse()->getStatusCode() : null;
                return [
                    'tipo' => 'mensaje_error',
                    'contenido' => "Error HTTP $statusCode al consultar el documento, batch en proceso de validacion por la DIAN"
                ];
            } catch (\Exception $e) {
                return [
                    'tipo' => 'mensaje_error',
                    'contenido' => 'Excepcion: ' . $e->getMessage(),
                ];
            }

            $obj_resultado = new ResultadoEnvioOsei();
            $mensaje = $obj_resultado->almacenar_resultado(
                $response_dian,
                $json_doc_electronico_enviado,
                $this->doc_encabezado->id
            );
        }

        return json_decode(json_encode($mensaje));
    }

    public function preparar_cadena_json_factura($auth_token)
    {
        $send_dian = 'true';
        $send_email = config('facturacion_electronica.enviar_email_clientes');

        $email_cliente = \App\FacturacionElectronica\Services\InvoiceRecipientEmail::resolve($this->doc_encabezado);
        $email_copia = trim((string)config('facturacion_electronica.email_copia_factura'));
        $lista_emails = $email_cliente;
        if ($email_copia != '') {
            $lista_emails .= ';' . $email_copia;
        }

        if (!$this->isValidEmail($email_cliente)) {
            $send_email = 'false';
            $lista_emails = $email_copia;
        }

        $global = (new \App\FacturacionElectronica\Services\PosInvoiceChargesService())
            ->getOseiGlobalAllowanceCharge($this->doc_encabezado);
        $global_json = $global === null ? '' : ',"global_allowance_charge": ' . json_encode($global, JSON_UNESCAPED_UNICODE);

        $json = '{ "actions": {"send_dian": ' . $send_dian . ',"send_email": ' . $send_email . ',"email": ' . $this->jsonString($lista_emails) . '},"invoice": {' . $this->get_encabezado_factura($auth_token) . ',"items": ' . $this->get_lineas_registros() . $global_json . '},"aditional_info": ' . $this->get_aditional_info() . '}';
        // El POS comparte este generador: normalizar tambien antes del envio.
        $payload = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            // Conservar el error para la validacion del emisor.
            return $json;
        }

        return json_encode(PayloadNormalizer::normalize($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function preparar_cadena_json_nota_credito($auth_token, $factura_doc_encabezado)
    {
        $send_dian = 'true';
        $send_email = config('facturacion_electronica.enviar_email_clientes');

        $email_cliente = \App\FacturacionElectronica\Services\InvoiceRecipientEmail::resolve($this->doc_encabezado);
        $email_copia = trim((string)config('facturacion_electronica.email_copia_factura'));
        $lista_emails = $email_cliente;
        if ($email_copia != '') {
            $lista_emails .= ';' . $email_copia;
        }

        if (!$this->isValidEmail($email_cliente)) {
            $send_email = 'false';
            $lista_emails = $email_copia;
        }

        $prefixFE = $factura_doc_encabezado->tipo_documento_app->prefijo;
        $numberFE = (string) $factura_doc_encabezado->consecutivo;

        $endpointGetCufe = "https://osei.com.co/api/v1/invoices/get_cufe/{$prefixFE}/{$numberFE}/{$auth_token}";

        try {
            $response = $this->clienteHttpCufe()->get($endpointGetCufe, [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'auth-token' => $auth_token,
                ],
            ]);

            $responseBody = (string) $response->getBody();
        } catch (\GuzzleHttp\Exception\RequestException $e) {
            $statusCode = $e->getResponse() ? $e->getResponse()->getStatusCode() : null;
            $responseBody = $e->getResponse() ? (string) $e->getResponse()->getBody() : '';
            $errorMessage = $this->decodeErrorResponseBody($responseBody);

            if ($errorMessage === '') {
                $errorMessage = $e->getMessage();
            }

            return [
                'tipo' => 'mensaje_error',
                'contenido' => 'No se pudo consultar el CUFE de la factura relacionada en OSEI. HTTP ' . $statusCode . ': ' . $errorMessage
            ];
        }

        $response_dian = json_decode($responseBody, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($response_dian)) {
            Log::error('Respuesta invalida de OSEI al consultar CUFE.', [
                'endpoint' => $endpointGetCufe,
                'respuesta' => $responseBody,
                'json_error' => json_last_error_msg(),
                'documento_id' => $this->doc_encabezado->id ?? null,
            ]);

            return [
                'tipo' => 'mensaje_error',
                'contenido' => 'OSEI retorno una respuesta invalida al consultar el CUFE de la factura relacionada.'
            ];
        }

        if (isset($response_dian['tipo']) && $response_dian['tipo'] == 'mensaje_error') {
            return [
                'tipo' => 'mensaje_error',
                'contenido' => isset($response_dian['contenido']) ? $response_dian['contenido'] : 'OSEI no retorno el CUFE de la factura relacionada.'
            ];
        } elseif (isset($response_dian['contenido']['cufe'])) {
            $invoice_id = $response_dian['contenido']['cufe'];
            $billing_reference_issue_date = $this->normalizeDateToDmy($response_dian['contenido']['issue_date'] ?? '', $this->normalizeDateToDmy($factura_doc_encabezado->fecha));
        } else {
            Log::warning('OSEI no retorno CUFE para la factura relacionada.', [
                'endpoint' => $endpointGetCufe,
                'respuesta' => $response_dian,
                'documento_id' => $this->doc_encabezado->id ?? null,
            ]);

            return [
                'tipo' => 'mensaje_error',
                'contenido' => 'OSEI no retorno el CUFE de la factura relacionada. Verifique que la factura ' . $prefixFE . ' ' . $numberFE . ' este aceptada por la DIAN en OSEI.'
            ];
        }

        try {
            $global = (new \App\FacturacionElectronica\Services\PosInvoiceChargesService())->getOseiGlobalForCreditNote(
                $this->doc_encabezado, $factura_doc_encabezado, $response_dian['contenido']['payable_amount'] ?? null
            );
        } catch (\UnexpectedValueException $e) {
            return [
                'tipo' => 'mensaje_error',
                'contenido' => 'No se pudo calcular el cargo global de la factura relacionada. ' . $e->getMessage()
            ];
        }
        $global_json = $global === null ? '' : ',"global_allowance_charge": ' . json_encode($global, JSON_UNESCAPED_UNICODE);

        return '{"actions": {"send_dian": ' . $send_dian . ',"send_email": ' . $send_email . ',"email": ' . $this->jsonString($lista_emails) . '},"credit_note": {' . $this->get_encabezado_nota_credito($auth_token, $invoice_id, $prefixFE, $numberFE, $billing_reference_issue_date) . ',"customer": ' . $this->get_datos_cliente() . ',"items": ' . $this->get_lineas_registros() . ',"charges": []' . $global_json . '},"aditional_info": ' . $this->get_aditional_info() . '}';
    }

    protected function clienteHttpCufe()
    {
        return new \GuzzleHttp\Client([
            'timeout' => 30,
            'connect_timeout' => 10,
        ]);
    }

    public function get_aditional_info()
    {
        $aditionalInfo = json_decode((new PrintServices())->get_etiquetas_for_osei(), true);
        if (!is_array($aditionalInfo)) {
            $aditionalInfo = [];
        }

        return $this->jsonData($aditionalInfo);
    }

    /**
     * Prefijo con el que este documento se envió (o se enviaría) a OSEI: el
     * mismo criterio de get_encabezado_factura para facturas y de
     * get_encabezado_nota_credito para notas, para que el PDF y el reenvío de
     * correo busquen el documento con el prefijo correcto.
     */
    public function prefijo_osei()
    {
        if ($this->tipo_transaccion === 'factura') {
            return $this->resolucionFacturaParaOsei()->prefijo;
        }

        return $this->doc_encabezado->tipo_documento_app->prefijo;
    }

    private function resolucionFacturaParaOsei()
    {
        $resolucion = (object)['prefijo' => 'FEE', 'numero_resolucion' => 18760000001];
        if ($this->env == 'PRODUCCION') {
            $resolucion = $this->doc_encabezado->resolucion_facturacion();
        }

        if ($resolucion == null) {
            $resolucion = (object)['prefijo' => $this->doc_encabezado->tipo_documento_app->prefijo, 'numero_resolucion' => 18760000001];
        }

        return $resolucion;
    }

    public function get_encabezado_factura($auth_token)
    {
        $payment_means_type = 'DEBITO';
        if ($this->doc_encabezado->forma_pago == 'credito') {
            $payment_means_type = 'CREDITO';
        }

        $payment_means = 'MUTUAL_AGREEMENT';

        $resolucion = $this->resolucionFacturaParaOsei();

        $flexible = 'true';

        $notes = '-';
        $notes2 = '-';
        if (!empty($this->doc_encabezado->descripcion)) {
            $notes = $this->sanitizeJsonText(\App\FacturacionElectronica\Services\DocumentNotesText::normalize($this->doc_encabezado->descripcion));

            $arr_notes = explode(' ', $notes);
            $el_primero = true;
            foreach ($arr_notes as $value) {
                if ($el_primero) {
                    $notes2 = $value;
                    $el_primero = false;
                } else {
                    $notes2 .= ' ' . $value;
                }
            }
        }

        $fecha_vencimiento = $this->doc_encabezado->fecha_vencimiento;
        if (explode('-', $fecha_vencimiento)[0] == '0000') {
            $fecha_vencimiento = $this->doc_encabezado->fecha;
        }

        $currency = 'COP';
        $resolucionFactura = $this->doc_encabezado->resolucion_facturacion();
        $start_date = '';
        $end_date = '';
        $from = 0;
        $to = 0;

        if ($resolucionFactura != null) {
            $start_date = date_format(date_create($resolucionFactura->fecha_expedicion), 'd/m/Y');
            $end_date = date_format(date_create($resolucionFactura->fecha_expiracion), 'd/m/Y');
            $from = $resolucionFactura->numero_fact_inicial;
            $to = $resolucionFactura->numero_fact_final;
        }

        return '"env": ' . $this->jsonString($this->env) . ',"authorization_token": ' . $this->jsonString($auth_token) . ',"number":' . $this->doc_encabezado->consecutivo . ',"issue_date": ' . $this->jsonString(date_format(date_create($this->doc_encabezado->fecha), 'd/m/Y')) . ',"payment_date": ' . $this->jsonString(date_format(date_create($fecha_vencimiento), 'd/m/Y')) . ',"invoice_type_code": ' . $this->jsonString($this->invoice_type_code) . ',"payment_means_type": ' . $this->jsonString($payment_means_type) . ',"payment_means": ' . $this->jsonString($payment_means) . ',"currency":' . $this->jsonString($currency) . ',"resolution":{"number":' . $this->jsonString($resolucion->numero_resolucion) . ',"prefix":' . $this->jsonString($resolucion->prefijo) . ',"flexible":' . $this->jsonString($flexible) . ',"start_date": ' . $this->jsonString($start_date) . ',"end_date": ' . $this->jsonString($end_date) . ',"from": ' . $from . ',"to": ' . $to . '},"anotation":' . $this->jsonString($notes2) . ', "customer": ' . $this->get_datos_cliente();
    }

    public function get_encabezado_nota_credito($auth_token, $invoice_id, $prefixFE, $numberFE, $billing_reference_issue_date)
    {
        $payment_means_type = $this->doc_encabezado->forma_pago == 'credito' ? 'CREDITO' : 'DEBITO';
        $payment_means = 'MUTUAL_AGREEMENT';
        $purpose_code = 1;
        $reason = 'DEVOLUCION';
        $issue_date = $this->normalizeDateToDmy($this->doc_encabezado->fecha, date('d/m/Y'));
        $payment_date = $this->normalizeDateToDmy($this->doc_encabezado->fecha_vencimiento, $issue_date);

        $currency = 'COP';
        $type = 'NOTA_CREDITO';
        $notes = '-';
        $notes2 = '-';
        if (!empty($this->doc_encabezado->descripcion)) {
            $notes = $this->sanitizeJsonText(\App\FacturacionElectronica\Services\DocumentNotesText::normalize($this->doc_encabezado->descripcion));

            $arr_notes = explode(' ', $notes);
            $el_primero = true;
            foreach ($arr_notes as $value) {
                if ($el_primero) {
                    $notes2 = $value;
                    $el_primero = false;
                } else {
                    $notes2 .= ' ' . $value;
                }
            }
        }

        return '"env": ' . $this->jsonString($this->env) . ',"anotation":' . $this->jsonString($notes2) . ',"type":' . $this->jsonString($type) . ',"authorization_token": ' . $this->jsonString($auth_token) . ',"issue_date": ' . $this->jsonString($issue_date) . ',"payment_means_type": ' . $this->jsonString($payment_means_type) . ',"payment_means": ' . $this->jsonString($payment_means) . ',"payment_date": ' . $this->jsonString($payment_date) . ',"reason": ' . $this->jsonString($reason) . ',"purpose_code": ' . $this->jsonString($purpose_code) . ',"number":' . $this->doc_encabezado->consecutivo . ',"currency":' . $this->jsonString($currency) . ',"related_invoice":{"cufe":' . $this->jsonString($invoice_id) . ',"number":' . $this->jsonString($numberFE) . ',"prefix":' . $this->jsonString($prefixFE) . ',"issue_date":' . $this->jsonString($this->normalizeDateToDmy($billing_reference_issue_date, $issue_date)) . '}' . ',"resolution":{"prefix":' . $this->jsonString($this->doc_encabezado->tipo_documento_app->prefijo) . '}';
    }

    public function get_lineas_registros()
    {
        $string_items = '[';

        $lineas_registros = $this->doc_encabezado->lineas_registros;
        $es_primera_linea = true;
        foreach ($lineas_registros as $linea) {
            if (!$es_primera_linea) {
                $string_items .= ',';
            }

            $provider_values = (new InvoiceTotalsService())->getProviderLineValues($linea, $this->cantidadDecimales);
            $price = $provider_values->price;
            $original_price = 0;
            if ($price == 0) {
                $price = $linea->item->get_costo_promedio() * (1 + 10 / 100);
                $original_price = $price;
                $linea->tasa_descuento = 100;
                $provider_values->total_discount = $price * $provider_values->quantity;
            }

            $unidad_medida = $linea->item->unidad_medida1;

            $quantity = $provider_values->quantity;
            $priceValue = abs((float) $price);
            $string_items .= '{"sku": ' . $this->jsonString($linea->item->id) . ',"u.m": ' . $this->jsonString($unidad_medida) . ',"description": ' . $this->jsonString($linea->item->descripcion) . ',"quantity": ' . number_format($quantity, $provider_values->decimals, '.', '') . ',"price": ' . number_format($priceValue, $provider_values->decimals, '.', '');

            if ($original_price != 0) {
                $string_items .= ',"original_price": ' . $original_price;
            }

            if ($linea->tasa_descuento != 0) {
                $string_items .= ',"discount_rate": ' . $linea->tasa_descuento;
            }

            $tax_category = config('ventas.etiqueta_impuesto_principal');
            $impuesto = $linea->impuesto;

            if ($impuesto == null) {
                $impuesto = $linea->item->impuesto;
            }
            if ($impuesto->tax_category != null && $impuesto->tax_category != '') {
                $tax_category = $impuesto->tax_category;
            }
            $vlor_total_desc = $provider_values->total_discount;
            $taxable_amount = $provider_values->taxable_amount;

            $string_items .= ',"taxes": [  {    "tax_rate": ' . number_format((float) $linea->tasa_impuesto, $provider_values->decimals, '.', '') . ',"taxable_amount": ' . number_format($taxable_amount, $provider_values->decimals, '.', '') . ',"total_discount": ' . number_format($vlor_total_desc, $provider_values->decimals, '.', '') . ',"tax_category": ' . $this->jsonString($tax_category) . '}]}';
            $es_primera_linea = false;
        }

        $string_items .= ']';

        return $string_items;
    }

    public function get_datos_cliente()
    {
        $cliente = (new DocumentHeaderService())->get_cliente($this->doc_encabezado);

        $party_type = 'PERSONA_JURIDICA';
        $legal_name = $cliente->tercero->descripcion;
        $trade_name = '';
        $tax_level_code = $cliente->tercero->tax_level_code;

        if ($cliente->tercero->tipo == 'Persona natural') {
            $party_type = 'PERSONA_NATURAL';
        }

        if ($cliente->tercero->razon_social != '') {
            $legal_name = $cliente->tercero->razon_social;
            $trade_name = $cliente->tercero->descripcion;
        }

        if (!is_string($tax_level_code) || trim($tax_level_code) === '') {
            $tax_level_code = 'O-47';
        }

        $tax_scheme_id = '01';
        if ($cliente->tercero->numero_identificacion == '222222222222' || $cliente->tercero->numero_identificacion == '222222222') {
            $tax_scheme_id = 'ZZ';
            $legal_name = 'CONSUMIDOR FINAL';
            $trade_name = '';
        }

        $legal_name = $this->sanitizeLegalName($legal_name);
        $trade_name = $this->sanitizeLegalName($trade_name);

        $department_id = substr($cliente->tercero->ciudad->id, 3, 2);
        $city_id = substr($cliente->tercero->ciudad->id, 5, strlen($cliente->tercero->ciudad->id) - 1);

        $address_line = $cliente->tercero->ciudad->descripcion;
        if ($cliente->tercero->direccion1 != '') {
            $address_line = $cliente->tercero->direccion1;
        }
        $verification_digit = $cliente->tercero->digito_verificacion;
        if ($tax_scheme_id == 'ZZ') {
            $verification_digit = '';
        }

        $party_identification_type = $cliente->tercero->id_tipo_documento_id;

        return '{"email": ' . $this->jsonString(\App\FacturacionElectronica\Services\InvoiceRecipientEmail::resolve($this->doc_encabezado, $cliente->tercero->email)) . ',"phone": ' . $this->jsonString($cliente->tercero->telefono1) . ',"type": ' . $this->jsonString($party_type) . ',"legal_name": ' . $this->jsonString($legal_name) . ',"trade_name":' . $this->jsonString($trade_name) . ',"identification_number": ' . $this->jsonString($cliente->tercero->numero_identificacion) . ',"identification_type": ' . $this->jsonString($party_identification_type) . ',"verification_digit": ' . $this->jsonString($verification_digit) . ',"tax_level_code": ' . $this->jsonString($tax_level_code) . ',"tax_scheme_id": ' . $this->jsonString($tax_scheme_id) . ',"department": ' . $this->jsonString($department_id) . ',"city": ' . $this->jsonString($city_id) . ',"address_line": ' . $this->jsonString($address_line) . '}';
    }
}
