<?php
/**
 * ============================================
 * SaaS de Gerar PIX - Sistema de Pix Dinâmico
 * ============================================
 * Classe de Integração com a API Pagamento Seguro MP
 *
 * O nome da classe foi mantido por compatibilidade com o projeto original,
 * mas toda a comunicação foi migrada da antiga API DHR para a nova API
 * documentada em https://api.pagamentoseguromp.com/v1/payment.
 *
 * Suporta CPF e CNPJ e cria exclusivamente pagamentos via PIX.
 */

require_once __DIR__ . '/config.php';

class DHRApi {

    /**
     * URL do endpoint de pagamento.
     * @var string
     */
    private $apiUrl;

    /**
     * Header de autenticação Bearer.
     * @var string
     */
    private $authHeader;

    /**
     * Último erro ocorrido.
     * @var string|null
     */
    private $lastError = null;

    /**
     * Último código HTTP de resposta.
     * @var int
     */
    private $lastHttpCode = 0;

    /**
     * Construtor da classe.
     */
    public function __construct() {
        $this->apiUrl = PAYMENT_ENDPOINT;
        $this->authHeader = getAuthHeader();
    }

    /**
     * Cria uma cobrança PIX dinâmica.
     *
     * @param float $valor Valor em reais (ex: 10.50)
     * @param string $nome Nome completo do pagador ou Razão Social
     * @param string $documento CPF ou CNPJ do pagador (apenas números)
     * @param string $tipoDocumento Tipo do documento: 'cpf' ou 'cnpj'
     * @param string|null $email Email do pagador (opcional)
     * @param string|null $ip IP do pagador (opcional)
     * @return array|false Retorna array com dados do PIX ou false em caso de erro
     */
    public function criarPixDinamico($valor, $nome, $documento, $tipoDocumento = 'cpf', $email = null, $ip = null) {
        $this->lastError = null;

        if (!isApiConfigured()) {
            $this->lastError = 'Chave da API não configurada. Configure PAGAMENTO_SEGURO_API_KEY no ambiente.';
            return false;
        }

        $tipoDocumento = strtolower(trim($tipoDocumento));

        if (!$this->validarValor($valor)) {
            $this->lastError = 'Valor inválido. Informe um valor maior que zero.';
            return false;
        }

        if ($tipoDocumento === 'cpf') {
            if (!$this->validarCPF($documento)) {
                $this->lastError = 'CPF inválido. Verifique o número informado.';
                return false;
            }
        } elseif ($tipoDocumento === 'cnpj') {
            if (!$this->validarCNPJ($documento)) {
                $this->lastError = 'CNPJ inválido. Verifique o número informado.';
                return false;
            }
        } else {
            $this->lastError = 'Tipo de documento inválido. Use "cpf" ou "cnpj".';
            return false;
        }

        if (empty(trim($nome))) {
            $this->lastError = 'Nome do pagador é obrigatório.';
            return false;
        }

        $documentoLimpo = preg_replace('/[^0-9]/', '', $documento);

        $email = $this->normalizarEmail($email, $documentoLimpo);
        $telefone = $this->normalizarTelefone(PAYMENT_DEFAULT_PHONE);

        $valorCentavos = (int) round(floatval($valor) * 100);
        $nomeSanitizado = $this->sanitizarNome($nome);
        $externalRef = 'pix_' . date('YmdHis') . '_' . substr(bin2hex(random_bytes(6)), 0, 12);

        $payload = [
            'amount' => $valorCentavos,
            'currency' => PAYMENT_CURRENCY,
            'method' => PAYMENT_METHOD,
            'description' => PAYMENT_DESCRIPTION,
            'externalRef' => $externalRef,
            'payer' => [
                'name' => $nomeSanitizado,
                'taxId' => $documentoLimpo,
                'email' => $email,
                'phone' => $telefone
            ],
            'items' => [
                [
                    'quantity' => 1,
                    'name' => PAYMENT_ITEM_NAME,
                    'price' => $valorCentavos,
                    'type' => PAYMENT_ITEM_TYPE
                ]
            ]
        ];

        if (!empty(PAYMENT_NOTIFICATION_URL)) {
            $payload['notificationUrl'] = PAYMENT_NOTIFICATION_URL;
        }

        $ipPublico = $this->normalizarIpPublico($ip);
        if (!empty($ipPublico)) {
            $payload['ip'] = $ipPublico;
        }

        $response = $this->fazerRequisicao($payload);

        if ($response === false) {
            return false;
        }

        return $this->processarResposta($response, $payload);
    }

    /**
     * Faz a requisição HTTP via cURL.
     *
     * @param array $payload Dados a serem enviados
     * @return array|false Resposta decodificada ou false em caso de erro
     */
    private function fazerRequisicao($payload) {
        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL => $this->apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Authorization: ' . $this->authHeader,
                'Content-Type: application/json'
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        $response = curl_exec($curl);
        $this->lastHttpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);

        curl_close($curl);

        if ($curlError) {
            $this->lastError = 'Erro de conexão: ' . $curlError;
            return false;
        }

        $data = json_decode($response, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->lastError = 'Erro ao processar resposta da API. Resposta recebida: ' . substr((string)$response, 0, 300);
            return false;
        }

        return $data;
    }

    /**
     * Processa a resposta da nova API.
     *
     * @param array $response Resposta da API
     * @param array $payload Payload original usado na criação
     * @return array|false Dados processados ou false em caso de erro
     */
    private function processarResposta($response, $payload = []) {
        if ($this->lastHttpCode >= 400 || isset($response['error'])) {
            $this->lastError = $this->extrairMensagemErro($response);
            return false;
        }

        $pixData = $response['data'] ?? [];
        $codigoPix = $pixData['copypaste'] ?? $response['copypaste'] ?? null;

        if (empty($codigoPix)) {
            $this->lastError = 'Resposta da API não contém o campo PIX copia e cola (data.copypaste).';
            return false;
        }

        $amount = $response['amount'] ?? ($payload['amount'] ?? 0);
        $payer = $response['payer'] ?? ($payload['payer'] ?? []);

        return [
            'sucesso' => true,
            'transacao_id' => $response['id'] ?? null,
            'status' => $response['status'] ?? 'PENDING',
            'valor' => $amount / 100,
            'valor_formatado' => 'R$ ' . number_format($amount / 100, 2, ',', '.'),
            'pix' => [
                'codigo_copia_cola' => $codigoPix,
                'data_expiracao' => $pixData['expirationDate'] ?? $response['expirationDate'] ?? null,
                'end2end_id' => $pixData['e2e'] ?? null,
                'url_comprovante' => $pixData['receiptUrl'] ?? null
            ],
            'cliente' => [
                'nome' => $payer['name'] ?? null,
                'documento' => $payer['taxId'] ?? null,
                'tipo_documento' => isset($payer['taxId']) && strlen(preg_replace('/[^0-9]/', '', $payer['taxId'])) === 14 ? 'cnpj' : 'cpf'
            ],
            'external_ref' => $response['externalRef'] ?? ($payload['externalRef'] ?? null),
            'criado_em' => $response['createdAt'] ?? null,
            'resposta_completa' => $response
        ];
    }

    /**
     * Extrai uma mensagem de erro legível da resposta da API.
     *
     * @param array $response
     * @return string
     */
    private function extrairMensagemErro($response) {
        if (isset($response['message'])) {
            return 'Erro da API: ' . (is_array($response['message']) ? json_encode($response['message'], JSON_UNESCAPED_UNICODE) : $response['message']);
        }

        if (isset($response['error'])) {
            return 'Erro da API: ' . (is_array($response['error']) ? json_encode($response['error'], JSON_UNESCAPED_UNICODE) : $response['error']);
        }

        if (isset($response['errors'])) {
            return 'Erro da API: ' . json_encode($response['errors'], JSON_UNESCAPED_UNICODE);
        }

        return 'Erro desconhecido da API. Código HTTP: ' . $this->lastHttpCode;
    }

    /**
     * Valida o valor informado.
     *
     * @param mixed $valor Valor a ser validado
     * @return bool
     */
    private function validarValor($valor) {
        if (!is_numeric($valor)) {
            return false;
        }
        return floatval($valor) > 0;
    }

    /**
     * Valida CPF.
     *
     * @param string $cpf CPF a ser validado
     * @return bool
     */
    private function validarCPF($cpf) {
        $cpf = preg_replace('/[^0-9]/', '', $cpf);

        if (strlen($cpf) != 11) {
            return false;
        }

        if (preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        $soma = 0;
        for ($i = 0; $i < 9; $i++) {
            $soma += intval($cpf[$i]) * (10 - $i);
        }
        $resto = $soma % 11;
        $dv1 = ($resto < 2) ? 0 : 11 - $resto;

        if (intval($cpf[9]) != $dv1) {
            return false;
        }

        $soma = 0;
        for ($i = 0; $i < 10; $i++) {
            $soma += intval($cpf[$i]) * (11 - $i);
        }
        $resto = $soma % 11;
        $dv2 = ($resto < 2) ? 0 : 11 - $resto;

        if (intval($cpf[10]) != $dv2) {
            return false;
        }

        return true;
    }

    /**
     * Valida CNPJ.
     *
     * @param string $cnpj CNPJ a ser validado
     * @return bool
     */
    private function validarCNPJ($cnpj) {
        $cnpj = preg_replace('/[^0-9]/', '', $cnpj);

        if (strlen($cnpj) != 14) {
            return false;
        }

        if (preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }

        $soma = 0;
        $multiplicadores1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        for ($i = 0; $i < 12; $i++) {
            $soma += intval($cnpj[$i]) * $multiplicadores1[$i];
        }

        $resto = $soma % 11;
        $dv1 = ($resto < 2) ? 0 : 11 - $resto;

        if (intval($cnpj[12]) != $dv1) {
            return false;
        }

        $soma = 0;
        $multiplicadores2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        for ($i = 0; $i < 13; $i++) {
            $soma += intval($cnpj[$i]) * $multiplicadores2[$i];
        }

        $resto = $soma % 11;
        $dv2 = ($resto < 2) ? 0 : 11 - $resto;

        if (intval($cnpj[13]) != $dv2) {
            return false;
        }

        return true;
    }

    /**
     * Sanitiza o nome do cliente.
     *
     * @param string $nome Nome a ser sanitizado
     * @return string Nome sanitizado
     */
    private function sanitizarNome($nome) {
        $nome = strip_tags($nome);
        $nome = preg_replace('/\s+/', ' ', trim($nome));
        return substr($nome, 0, 100);
    }

    /**
     * Normaliza o e-mail do pagador.
     *
     * A API valida o formato do e-mail. Por isso, quando a interface não coleta
     * esse campo ou recebe um valor inválido, usamos um domínio público de
     * exemplo em vez de domínios locais como .local.
     *
     * @param string|null $email
     * @param string $documentoLimpo
     * @return string
     */
    private function normalizarEmail($email, $documentoLimpo) {
        $email = is_string($email) ? trim($email) : '';

        if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return strtolower($email);
        }

        return 'pagador.' . $documentoLimpo . '@example.com';
    }

    /**
     * Normaliza telefone para o formato numérico esperado pela API.
     *
     * @param string|null $telefone
     * @return string
     */
    private function normalizarTelefone($telefone) {
        $telefone = preg_replace('/[^0-9]/', '', (string)$telefone);

        if (strlen($telefone) < 10 || strlen($telefone) > 11) {
            return '11999990000';
        }

        return $telefone;
    }

    /**
     * Usa o IP apenas quando ele é público e válido.
     *
     * Ambientes locais e proxies podem enviar 127.0.0.1, 10.x.x.x ou outros IPs
     * reservados; alguns validadores de gateway rejeitam esses valores.
     *
     * @param string|null $ip
     * @return string|null
     */
    private function normalizarIpPublico($ip) {
        $ip = is_string($ip) ? trim($ip) : '';

        if (empty($ip)) {
            return null;
        }

        if (strpos($ip, ',') !== false) {
            $ip = trim(explode(',', $ip)[0]);
        }

        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        return filter_var($ip, FILTER_VALIDATE_IP, $flags) ? $ip : null;
    }

    /**
     * Retorna o último erro ocorrido.
     *
     * @return string|null
     */
    public function getLastError() {
        return $this->lastError;
    }

    /**
     * Retorna o último código HTTP.
     *
     * @return int
     */
    public function getLastHttpCode() {
        return $this->lastHttpCode;
    }

    /**
     * Gera QR Code em formato URL a partir do código PIX.
     *
     * @param string $pixCode Código PIX copia e cola
     * @param int $size Tamanho do QR Code em pixels
     * @return string URL do QR Code
     */
    public function gerarQRCode($pixCode, $size = 300) {
        return 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&data=' . urlencode($pixCode);
    }

    /**
     * Gera QR Code em base64 usando serviço externo.
     *
     * @param string $pixCode Código PIX
     * @return string|false Base64 do QR Code ou false em caso de erro
     */
    public function gerarQRCodeBase64($pixCode) {
        $url = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=' . urlencode($pixCode);

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        $imageData = curl_exec($curl);
        curl_close($curl);

        if ($imageData) {
            return 'data:image/png;base64,' . base64_encode($imageData);
        }

        return false;
    }
}
