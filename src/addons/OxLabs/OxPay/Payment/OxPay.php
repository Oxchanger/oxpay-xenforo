<?php
/**
 * OxPay Crypto Payment Provider for XenForo 2.2 / 2.3
 *
 * Accept USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, ERC-20), USDC, TON, SOL,
 * BTC, and more for XenForo User Upgrades and purchasables via OxPay.
 *
 * @package   OxLabs\OxPay
 * @author    OxWallet / OxLabs <https://oxwallet.app/oxpay>
 * @license   MIT
 * @version   1.0.0
 * @link      https://github.com/Oxchanger/oxpay-xenforo
 */

namespace OxLabs\OxPay\Payment;

use XF\Entity\PaymentProfile;
use XF\Entity\PurchaseRequest;
use XF\Http\Request;
use XF\Mvc\Controller;
use XF\Payment\AbstractProvider;
use XF\Payment\CallbackState;
use XF\Purchasable\Purchase;

class OxPay extends AbstractProvider
{
    public const PLUGIN_VERSION = '1.0.0';

    public function getTitle()
    {
        return 'OxPay Crypto Payment Gateway';
    }

    public function supportsRecurring(PaymentProfile $paymentProfile, $unit, $amount, &$result = self::ERR_NO_RECURRING)
    {
        $result = self::ERR_NO_RECURRING;
        return false;
    }

    /**
     * Validate and normalize payment profile configuration options.
     *
     * @param array<string, mixed> $options
     * @param array<int, string>   $errors
     * @return bool
     */
    public function verifyConfig(array &$options, &$errors = [])
    {
        $apiUrl = rtrim(trim((string) ($options['api_url'] ?? 'https://oxwallet.app')), '/');
        if ($apiUrl === '') {
            $apiUrl = 'https://oxwallet.app';
        }
        $options['api_url'] = $apiUrl;

        $options['api_key']        = trim((string) ($options['api_key'] ?? ''));
        $options['webhook_secret'] = trim((string) ($options['webhook_secret'] ?? ''));
        $options['custody_mode']   = trim((string) ($options['custody_mode'] ?? ''));

        if ($options['api_key'] === '') {
            $errors[] = 'Please enter your OxPay API Key (X-OxPay-Key).';
        }

        if ($options['webhook_secret'] === '') {
            $errors[] = 'Please enter your OxPay Webhook Secret (HMAC-SHA256).';
        }

        if (!in_array($options['custody_mode'], ['', 'non_custodial', 'custodial'], true)) {
            $errors[] = 'Please select a valid OxPay custody mode.';
        }

        return empty($errors);
    }

    /**
     * Create an OxPay invoice and redirect the user to the hosted checkout page.
     *
     * @param Controller      $controller
     * @param PurchaseRequest $purchaseRequest
     * @param Purchase        $purchase
     * @return \XF\Mvc\Reply\AbstractReply
     */
    public function initiatePayment(Controller $controller, PurchaseRequest $purchaseRequest, Purchase $purchase)
    {
        $paymentProfile = $purchase->paymentProfile;
        $options        = $paymentProfile->options;

        $apiUrl      = $this->resolveApiUrl($options);
        $apiKey      = trim((string) ($options['api_key'] ?? ''));
        $custodyMode = trim((string) ($options['custody_mode'] ?? ''));

        if ($apiKey === '') {
            return $controller->error('OxPay payment gateway is not configured.');
        }

        if (!in_array($custodyMode, ['', 'non_custodial', 'custodial'], true)) {
            $custodyMode = '';
        }

        $purchaser = $purchase->purchaser;
        $webhookUrl = $this->getCallbackUrl();
        $separator  = strpos($webhookUrl, '?') === false ? '?' : '&';
        $webhookUrl .= $separator . 'profile_id=' . (int) $paymentProfile->payment_profile_id;

        $payload = [
            'amount'      => number_format((float) $purchase->cost, 2, '.', ''),
            'currency'    => strtoupper((string) $purchase->currency),
            'orderId'     => (string) $purchaseRequest->request_key,
            'title'       => (string) $purchase->title,
            'custodyMode' => $custodyMode,
            'returnUrl'   => (string) $purchase->returnUrl,
            'cancelUrl'   => (string) $purchase->cancelUrl,
            'webhookUrl'  => $webhookUrl,
            'customer'    => [
                'email' => $purchaser ? (string) $purchaser->email : '',
                'name'  => $purchaser ? (string) $purchaser->username : '',
            ],
            'metadata'    => [
                'platform'      => 'xenforo',
                'pluginVersion' => self::PLUGIN_VERSION,
                'requestKey'    => (string) $purchaseRequest->request_key,
            ],
        ];

        try {
            $client   = \XF::app()->http()->client();
            $response = $client->post($apiUrl . '/v1/pay/invoices', [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                    'X-OxPay-Key'  => $apiKey,
                ],
                'body'        => json_encode($payload),
                'timeout'     => 20,
                'http_errors' => false,
            ]);

            $statusCode = $response->getStatusCode();
            $data       = json_decode((string) $response->getBody(), true);
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'OxPay invoice creation failed: ');
            return $controller->error('Unable to reach OxPay payment gateway. Please try again later.');
        }

        if ($statusCode < 200 || $statusCode >= 300 || !is_array($data) || empty($data['ok']) || empty($data['invoice']['checkoutUrl'])) {
            $err = (is_array($data) && !empty($data['error']))
                ? (string) $data['error']
                : ('OxPay returned HTTP ' . $statusCode);
            return $controller->error('OxPay error: ' . $err);
        }

        $invoiceCode = (string) ($data['invoice']['invoiceCode'] ?? '');
        if ($invoiceCode !== '') {
            $purchaseRequest->provider_metadata = $invoiceCode;
            $purchaseRequest->save();
        }

        return $controller->redirect((string) $data['invoice']['checkoutUrl']);
    }

    /**
     * Fetch an existing OxPay invoice by invoiceCode.
     *
     * @param array<string, mixed> $options
     * @param string               $invoiceCode
     * @return array<string, mixed>|null
     */
    public function getInvoice(array $options, string $invoiceCode): ?array
    {
        $apiKey = trim((string) ($options['api_key'] ?? ''));
        if ($apiKey === '') {
            return null;
        }

        try {
            $client   = \XF::app()->http()->client();
            $response = $client->get($this->resolveApiUrl($options) . '/v1/pay/invoices/' . rawurlencode($invoiceCode), [
                'headers' => [
                    'Accept'      => 'application/json',
                    'X-OxPay-Key' => $apiKey,
                ],
                'timeout'     => 20,
                'http_errors' => false,
            ]);

            if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
                return null;
            }

            $data = json_decode((string) $response->getBody(), true);
            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'OxPay getInvoice failed: ');
            return null;
        }
    }

    /**
     * Parse incoming OxPay webhook request into a XenForo CallbackState object.
     *
     * @param Request $request
     * @return CallbackState
     */
    public function setupCallback(Request $request)
    {
        $state = new CallbackState();

        $rawBody   = (string) $request->getInputRaw();
        $data      = json_decode($rawBody, true);
        $dataArray = is_array($data) ? $data : [];
        $invoice   = isset($dataArray['invoice']) && is_array($dataArray['invoice']) ? $dataArray['invoice'] : [];

        $eventHeader = trim((string) $request->getServer('HTTP_X_OXPAY_EVENT', ''));
        $timestamp   = trim((string) $request->getServer('HTTP_X_OXPAY_TIMESTAMP', ''));
        $signature   = trim((string) $request->getServer('HTTP_X_OXPAY_SIGNATURE', ''));

        $event = $eventHeader !== '' ? $eventHeader : trim((string) ($dataArray['event'] ?? ''));

        $requestKey = !empty($invoice['externalOrderId'])
            ? (string) $invoice['externalOrderId']
            : (string) ($invoice['orderId'] ?? '');

        $invoiceCode = trim((string) ($invoice['invoiceCode'] ?? ''));
        $txHash      = trim((string) ($invoice['txHash'] ?? ''));
        $status      = strtoupper(trim((string) ($invoice['status'] ?? '')));

        $state->rawBody       = $rawBody;
        $state->payload       = $dataArray;
        $state->invoiceData   = $invoice;
        $state->event         = $event;
        $state->timestamp     = $timestamp;
        $state->signature     = $signature;
        $state->profileId     = $request->filter('profile_id', 'uint');
        $state->requestKey    = $requestKey;
        $state->invoiceCode   = $invoiceCode;
        $state->txHash        = $txHash;
        $state->transactionId = $txHash !== '' ? $txHash : $invoiceCode;
        $state->invoiceStatus = $status;
        $state->httpCode      = 200;

        if (isset($invoice['fiatAmount']) && is_numeric($invoice['fiatAmount'])) {
            $state->paymentAmount = (float) $invoice['fiatAmount'];
        } elseif (isset($invoice['amount']) && is_numeric($invoice['amount'])) {
            $state->paymentAmount = (float) $invoice['amount'];
        } else {
            $state->paymentAmount = 0.0;
        }

        return $state;
    }

    /**
     * Validate webhook HMAC-SHA256 signature and respond to `webhook.test`.
     *
     * @param CallbackState $state
     * @return bool
     */
    public function validateCallback(CallbackState $state)
    {
        $paymentProfile = $this->resolvePaymentProfileForState($state);
        if (!$paymentProfile) {
            $state->logType    = 'error';
            $state->logMessage = 'No active OxPay payment profile found to verify webhook.';
            $state->httpCode   = 401;
            return false;
        }

        $webhookSecret = trim((string) ($paymentProfile->options['webhook_secret'] ?? ''));
        if ($webhookSecret === '') {
            $state->logType    = 'error';
            $state->logMessage = 'OxPay webhook secret is not configured.';
            $state->httpCode   = 401;
            return false;
        }

        $expected = hash_hmac('sha256', (string) $state->timestamp . '.' . (string) $state->rawBody, $webhookSecret);
        if (empty($state->signature) || !hash_equals($expected, (string) $state->signature)) {
            $state->logType    = 'error';
            $state->logMessage = 'Invalid OxPay HMAC-SHA256 webhook signature.';
            $state->httpCode   = 401;
            return false;
        }

        if ($state->event === 'webhook.test') {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(200);
            }
            echo json_encode([
                'ok'      => true,
                'message' => 'OxPay XenForo webhook verified',
            ]);
            exit;
        }

        return true;
    }

    /**
     * Validate transaction identifier and enforce idempotency.
     *
     * @param CallbackState $state
     * @return bool
     */
    public function validateTransaction(CallbackState $state)
    {
        if (empty($state->requestKey)) {
            $state->logType    = 'error';
            $state->logMessage = 'Missing purchase request key in OxPay webhook.';
            $state->httpCode   = 400;
            return false;
        }

        if (!$state->getPurchaseRequest()) {
            $state->logType    = 'error';
            $state->logMessage = 'Purchase request not found for key: ' . $state->requestKey;
            $state->httpCode   = 404;
            return false;
        }

        if (empty($state->transactionId)) {
            $state->logType    = 'info';
            $state->logMessage = 'No transaction ID present on OxPay webhook.';
            return false;
        }

        $status = (string) $state->invoiceStatus;
        if ($status === 'PAID' || $status === 'OVERPAID') {
            $existingLogs = \XF::finder('XF:PaymentProviderLog')
                ->where('transaction_id', $state->transactionId)
                ->where('log_type', 'payment')
                ->total();

            if ($existingLogs > 0) {
                $state->logType    = 'info';
                $state->logMessage = 'Duplicate OxPay payment webhook ignored for transaction: ' . $state->transactionId;
                return false;
            }
        }

        return true;
    }

    /**
     * Map OxPay invoice status to XenForo payment result.
     *
     * @param CallbackState $state
     */
    public function getPaymentResult(CallbackState $state)
    {
        $status   = (string) $state->invoiceStatus;
        $invoice  = is_array($state->invoiceData) ? $state->invoiceData : [];
        $symbol   = (string) ($invoice['symbol'] ?? '');
        $received = (string) ($invoice['receivedCrypto'] ?? '');

        if ($status === 'PAID' || $status === 'OVERPAID') {
            $state->paymentResult = CallbackState::PAYMENT_RECEIVED;
        } elseif ($status === 'PARTIALLY_PAID') {
            $state->logType    = 'info';
            $state->logMessage = trim("OxPay partial payment received ({$received} {$symbol}). Tx: {$state->transactionId}");
        } elseif ($status === 'EXPIRED' || $status === 'FAILED') {
            $state->logType    = 'info';
            $state->logMessage = 'OxPay invoice ' . strtolower($status) . ' (' . $state->invoiceCode . ').';
        } else {
            $state->logType    = 'info';
            $state->logMessage = 'Unhandled OxPay invoice status: ' . $status;
        }
    }

    /**
     * Complete payment or record non-terminal status logs.
     *
     * @param CallbackState $state
     */
    public function completeTransaction(CallbackState $state)
    {
        if ($state->paymentResult === CallbackState::PAYMENT_RECEIVED) {
            parent::completeTransaction($state);
            return;
        }

        if (empty($state->logType)) {
            $state->logType = 'info';
        }
        if (empty($state->logMessage)) {
            $state->logMessage = 'OxPay callback processed with status ' . $state->invoiceStatus;
        }
    }

    /**
     * Populate log metadata stored in `xf_payment_provider_log`.
     *
     * @param CallbackState $state
     */
    public function prepareLogData(CallbackState $state)
    {
        $state->logDetails = [
            'event'        => $state->event,
            'invoiceCode'  => $state->invoiceCode,
            'status'       => $state->invoiceStatus,
            'txHash'       => $state->txHash,
            'amount'       => $state->paymentAmount,
            'invoice'      => $state->invoiceData,
        ];
    }

    /**
     * Resolve the normalized OxPay API base URL from profile options.
     *
     * @param array<string, mixed> $options
     * @return string
     */
    protected function resolveApiUrl(array $options): string
    {
        $url = rtrim(trim((string) ($options['api_url'] ?? 'https://oxwallet.app')), '/');
        return $url !== '' ? $url : 'https://oxwallet.app';
    }

    /**
     * Resolve the PaymentProfile associated with a CallbackState (supports `webhook.test`).
     *
     * @param CallbackState $state
     * @return PaymentProfile|null
     */
    protected function resolvePaymentProfileForState(CallbackState $state): ?PaymentProfile
    {
        $profile = $state->getPaymentProfile();
        if ($profile) {
            return $profile;
        }

        if (!empty($state->profileId)) {
            $found = \XF::em()->find('XF:PaymentProfile', (int) $state->profileId);
            if ($found && $found->provider_id === 'oxpay') {
                $state->paymentProfile = $found;
                return $found;
            }
        }

        $profiles = \XF::finder('XF:PaymentProfile')
            ->where('provider_id', 'oxpay')
            ->where('active', 1)
            ->fetch();

        foreach ($profiles as $candidate) {
            $secret = trim((string) ($candidate->options['webhook_secret'] ?? ''));
            if ($secret === '') {
                continue;
            }
            $expected = hash_hmac('sha256', (string) $state->timestamp . '.' . (string) $state->rawBody, $secret);
            if (!empty($state->signature) && hash_equals($expected, (string) $state->signature)) {
                $state->paymentProfile = $candidate;
                return $candidate;
            }
        }

        return $profiles->first() ?: null;
    }
}
