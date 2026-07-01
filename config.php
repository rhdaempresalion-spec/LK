<?php
/**
 * ============================================
 * SaaS de Gerar PIX - Configurações
 * ============================================
 *
 * Este arquivo carrega as configurações da nova API
 * de pagamentos via variáveis de ambiente.
 *
 * Configure no Railway, quando possível:
 * - PAGAMENTO_SEGURO_API_KEY
 * - PAYMENT_NOTIFICATION_URL (opcional)
 */

// ============================================
// CHAVE DA API DE PAGAMENTO PIX
// ============================================

// Chave Bearer da API. A chave informada pelo solicitante fica como fallback
// para facilitar o uso imediato do ZIP; recomenda-se configurar por variável
// de ambiente em produção.
define('PAYMENT_API_KEY', getenv('PAGAMENTO_SEGURO_API_KEY') ?: getenv('PAYMENT_API_KEY') ?: 'odTLYzppdxzpVpxMhQtMqKbs5jCkovV4YBrIRTvkLhY');

// ============================================
// CONFIGURAÇÕES DA API
// ============================================

define('PAYMENT_API_BASE_URL', rtrim(getenv('PAYMENT_API_BASE_URL') ?: 'https://api.pagamentoseguromp.com/v1', '/'));
define('PAYMENT_ENDPOINT', PAYMENT_API_BASE_URL . '/payment');

// URL de webhook para confirmação do pagamento. Deixe vazio se ainda não houver webhook configurado.
define('PAYMENT_NOTIFICATION_URL', getenv('PAYMENT_NOTIFICATION_URL') ?: '');

// ============================================
// CONFIGURAÇÕES DO PIX
// ============================================

// A nova documentação usa o método fixo PIX para criar cobranças.
define('PAYMENT_METHOD', 'PIX');
define('PAYMENT_CURRENCY', 'BRL');
define('PAYMENT_DESCRIPTION', getenv('PAYMENT_DESCRIPTION') ?: 'Pagamento via PIX');
define('PAYMENT_ITEM_NAME', getenv('PAYMENT_ITEM_NAME') ?: 'Pagamento via PIX');
define('PAYMENT_ITEM_TYPE', getenv('PAYMENT_ITEM_TYPE') ?: 'DIGITAL');

// Dados opcionais quando o frontend não coleta essas informações.
define('PAYMENT_DEFAULT_PHONE', getenv('PAYMENT_DEFAULT_PHONE') ?: '11999999999');

// Mantido por compatibilidade com versões anteriores da interface; a nova API não retorna expiração no exemplo.
define('PIX_EXPIRATION_DAYS', (int)(getenv('PIX_EXPIRATION_DAYS') ?: 1));

// ============================================
// CONFIGURAÇÕES DO SISTEMA
// ============================================

// Nome do sistema
define('SYSTEM_NAME', getenv('SYSTEM_NAME') ?: 'SaaS de Gerar PIX');

// Versão do Sistema
define('SYSTEM_VERSION', '1.2.0');

// Modo Debug (desativar em produção)
define('DEBUG_MODE', getenv('DEBUG_MODE') === 'true');

// Timezone
date_default_timezone_set('America/Sao_Paulo');

// ============================================
// FUNÇÕES AUXILIARES
// ============================================

/**
 * Gera o header de autenticação Bearer.
 *
 * @return string Header de autenticação
 */
function getAuthHeader() {
    return 'Bearer ' . PAYMENT_API_KEY;
}

/**
 * Verifica se a chave da API está configurada.
 *
 * @return bool
 */
function isApiConfigured() {
    return !empty(PAYMENT_API_KEY);
}

/**
 * Retorna configurações de erro baseado no modo debug.
 */
if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}
