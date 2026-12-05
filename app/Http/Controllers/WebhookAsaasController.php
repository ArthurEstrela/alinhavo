<?php

namespace App\Http\Controllers;

use App\Cobranca\Cobranca;
use App\Models\Fatura;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pagamentos confirmados pelo Asaas. O Asaas não assina o corpo: ele manda o token
 * combinado no cabeçalho asaas-access-token, e pode repetir o mesmo evento.
 */
class WebhookAsaasController extends Controller
{
    private const PAGOU = ['PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED_IN_CASH'];

    public function __invoke(Request $request, Cobranca $cobranca): JsonResponse
    {
        $esperado = (string) config('alinhavo.cobranca.asaas.token_webhook');
        if ($esperado === '' || ! hash_equals($esperado, (string) $request->header('asaas-access-token'))) {
            return response()->json(['erro' => 'token inválido'], 401);
        }

        $evento = (string) $request->input('event');
        $pagamento = (array) $request->input('payment', []);
        $id = (string) ($request->input('id') ?: $evento.':'.($pagamento['id'] ?? ''));

        try {
            DB::table('eventos_gateway')->insert([
                'gateway' => 'asaas', 'evento_id' => $id, 'tipo' => $evento,
                'dados' => json_encode($request->all()), 'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['ok' => true, 'repetido' => true]);
        }

        $fatura = isset($pagamento['id']) ? Fatura::where('gateway_id', $pagamento['id'])->first() : null;
        if ($fatura === null) {
            return response()->json(['ok' => true, 'ignorado' => true]);
        }

        if (in_array($evento, self::PAGOU, true)) {
            $data = $pagamento['clientPaymentDate'] ?? $pagamento['paymentDate'] ?? null;
            $cobranca->registrarPagamento($fatura, $data ? Carbon::parse($data) : now(), $this->forma($pagamento['billingType'] ?? null));
        } elseif (in_array($evento, ['PAYMENT_REFUNDED', 'PAYMENT_DELETED', 'PAYMENT_CHARGEBACK_REQUESTED'], true)) {
            Log::warning("Asaas: {$evento} na fatura {$fatura->id}. Confira no painel.");
            $fatura->update(['observacao' => "Asaas avisou {$evento} em ".now()->format('d/m/Y H:i')]);
        }

        return response()->json(['ok' => true]);
    }

    private function forma(?string $tipo): ?string
    {
        return match ($tipo) {
            'PIX' => 'Pix',
            'BOLETO' => 'Boleto',
            'CREDIT_CARD' => 'Cartão de crédito',
            'DEBIT_CARD' => 'Cartão de débito',
            default => $tipo,
        };
    }
}
