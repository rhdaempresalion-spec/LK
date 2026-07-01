# SaaS de Gerar PIX

Sistema de geração de PIX dinâmico integrado com a API Pagamento Seguro MP. Esta versão foi ajustada para trabalhar **apenas com pagamento via PIX**, usando o endpoint `POST /v1/payment` e autenticação `Authorization: Bearer <api-key>`.

## Funcionalidades

- Geração de PIX Copia e Cola
- QR Code dinâmico
- Interface clean e responsiva
- **Método de pagamento fixo: PIX**
- **Suporte a CPF e CNPJ**
- Validação completa de CPF e CNPJ
- Máscara automática de documentos
- Máscara de valores monetários
- Toggle intuitivo para seleção de tipo de documento

## Integração de Pagamento

A integração atual usa a seguinte configuração da documentação fornecida:

| Item | Configuração |
|---|---|
| Base URL | `https://api.pagamentoseguromp.com/v1` |
| Endpoint | `POST /payment` |
| Autenticação | `Authorization: Bearer <api-key>` |
| Método | `PIX` |
| Moeda | `BRL` |
| Valor | Sempre em centavos na chamada externa |

> A chave informada na solicitação foi configurada como fallback no arquivo `config.php` para facilitar o uso imediato. Para produção, recomenda-se configurar a variável `PAGAMENTO_SEGURO_API_KEY` no ambiente da hospedagem e não expor a chave no repositório público.

## Deploy no Railway

### 1. Faça fork ou clone este repositório

### 2. Crie um novo projeto no Railway

Acesse [railway.app](https://railway.app), clique em **New Project**, selecione **Deploy from GitHub repo** e escolha este repositório.

### 3. Configure as variáveis de ambiente

No Railway, vá em **Variables** e adicione:

| Variável | Descrição | Obrigatória |
|---|---|---|
| `PAGAMENTO_SEGURO_API_KEY` | Chave Bearer da API Pagamento Seguro MP | Sim, recomendado |
| `PAYMENT_API_BASE_URL` | Base URL da API, por padrão `https://api.pagamentoseguromp.com/v1` | Não |
| `PAYMENT_NOTIFICATION_URL` | URL do webhook para confirmação de status do pagamento | Não |
| `PAYMENT_DESCRIPTION` | Descrição enviada no pagamento | Não |
| `PAYMENT_ITEM_NAME` | Nome do item enviado no pagamento | Não |
| `PAYMENT_ITEM_TYPE` | Tipo do item, por padrão `DIGITAL` | Não |
| `PAYMENT_DEFAULT_PHONE` | Telefone padrão enviado ao gateway quando o formulário não coleta telefone | Não |
| `SYSTEM_NAME` | Nome do sistema, por padrão `SaaS de Gerar PIX` | Não |
| `DEBUG_MODE` | Modo debug, `true` ou `false`, por padrão `false` | Não |

### 4. Deploy automático

O Railway fará o deploy automaticamente após configurar as variáveis.

## Variáveis de Ambiente

```env
# OBRIGATÓRIA
PAGAMENTO_SEGURO_API_KEY=sua_chave_api_aqui

# OPCIONAIS
PAYMENT_API_BASE_URL=https://api.pagamentoseguromp.com/v1
PAYMENT_NOTIFICATION_URL=
PAYMENT_DESCRIPTION=Pagamento via PIX
PAYMENT_ITEM_NAME=Pagamento via PIX
PAYMENT_ITEM_TYPE=DIGITAL
PAYMENT_DEFAULT_PHONE=11999999999
SYSTEM_NAME=SaaS de Gerar PIX
DEBUG_MODE=false
```

## API - Uso Programático

### Endpoint local

```http
POST /api.php
Content-Type: application/json
```

### Payload para CPF

```json
{
    "nome": "João da Silva",
    "documento": "12345678901",
    "tipo_documento": "cpf",
    "valor": "150.00"
}
```

### Payload para CNPJ

```json
{
    "nome": "Empresa LTDA",
    "documento": "12345678000199",
    "tipo_documento": "cnpj",
    "valor": "1500.00"
}
```

### Payload enviado ao gateway

Internamente, o sistema converte o valor para centavos e envia uma cobrança PIX no formato abaixo:

```json
{
    "amount": 15000,
    "currency": "BRL",
    "method": "PIX",
    "description": "Pagamento via PIX",
    "externalRef": "pix_20260525123000_abc123def456",
    "payer": {
        "name": "João da Silva",
        "taxId": "12345678901",
        "email": "12345678901@pagador.local",
        "phone": "11999999999"
    },
    "items": [
        {
            "quantity": 1,
            "name": "Pagamento via PIX",
            "price": 15000,
            "type": "DIGITAL"
        }
    ]
}
```

### Resposta de Sucesso

```json
{
    "sucesso": true,
    "transacao_id": "pay_01HXYZ123ABC456DEF789",
    "status": "PENDING",
    "valor": 150.00,
    "valor_formatado": "R$ 150,00",
    "pix": {
        "codigo_copia_cola": "00020126...",
        "qrcode_url": "https://api.qrserver.com/v1/create-qr-code/?size=350x350&data=...",
        "qrcode_base64": "data:image/png;base64,...",
        "data_expiracao": null,
        "end2end_id": null
    },
    "cliente": {
        "nome": "João da Silva",
        "documento": "12345678901",
        "tipo_documento": "cpf"
    }
}
```

## Webhook

A documentação informa que atualizações de status devem ser recebidas por webhook, e não por polling contínuo. Caso tenha uma URL pública para receber notificações, configure a variável `PAYMENT_NOTIFICATION_URL`. O sistema atual gera a cobrança e exibe o QR Code; a confirmação automática de pagamento pode ser adicionada posteriormente em um endpoint de webhook dedicado.

## Estrutura do Projeto

```text
├── index.php          # Interface do usuário (CPF/CNPJ)
├── api.php            # Endpoint local para geração de PIX
├── DHRApi.php         # Classe de integração, mantida com nome original por compatibilidade
├── config.php         # Configurações e variáveis de ambiente
├── .htaccess          # Configurações Apache
├── Procfile           # Configuração Railway
├── nixpacks.toml      # Build config Railway
└── README.md          # Este arquivo
```

## Hospedagem Compartilhada

Para hospedar em servidor compartilhado tradicional:

1. Faça upload de todos os arquivos.
2. Edite `config.php` diretamente ou configure `PAGAMENTO_SEGURO_API_KEY` por variável de ambiente.
3. Certifique-se de que a extensão cURL do PHP está habilitada.
4. Se quiser receber confirmação automática de pagamento, configure `PAYMENT_NOTIFICATION_URL` apontando para um webhook público.

## Tecnologias

- PHP 8.x
- HTML5 / CSS3
- JavaScript (Vanilla)
- API Pagamento Seguro MP

## Changelog

### v1.2.0

- Migração da antiga API DHR para a API Pagamento Seguro MP.
- Autenticação alterada para `Authorization: Bearer <api-key>`.
- Criação de pagamento alterada para `POST /v1/payment`.
- Método de pagamento fixado como `PIX`.
- Resposta adaptada para consumir `data.copypaste` como código PIX copia e cola.

### v1.1.0

- Adicionado suporte a CNPJ.
- Toggle para seleção entre CPF e CNPJ.
- Validação completa de CNPJ com dígitos verificadores.
- Máscara automática para CNPJ no formato `00.000.000/0000-00`.
- Atualização da API para aceitar tipo de documento.
- Documentação atualizada.

### v1.0.0

- Versão inicial com suporte a CPF.

## Licença

MIT License
