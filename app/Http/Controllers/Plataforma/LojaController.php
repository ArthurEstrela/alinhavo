<?php

namespace App\Http\Controllers\Plataforma;

use App\Enums\Plano;
use App\Http\Controllers\Controller;
use App\Models\Assinatura;
use App\Models\EventoPlataforma;
use App\Models\Fatura;
use App\Models\Loja;
use App\Models\User;
use App\Plataforma\NovaLoja;
use App\Plataforma\SituacaoLoja;
use App\Support\Documento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Painel da plataforma: todas as lojas (RF62). Aqui não existe "loja atual":
 * as contagens leem as tabelas direto, sem o escopo por loja.
 */
class LojaController extends Controller
{
    public function index(Request $request): Response
    {
        $filtros = [
            'busca' => trim((string) $request->query('busca', '')) ?: null,
            'situacao' => in_array($request->query('situacao'), ['ativas', 'suspensas'], true) ? $request->query('situacao') : null,
        ];

        $lojas = Loja::query()
            ->withCount('usuarios')
            ->when($filtros['busca'], function ($q, string $busca) {
                $cnpj = Documento::limparCnpj($busca);
                $q->where(function ($q) use ($busca, $cnpj) {
                    $q->whereRaw('lower(nome) like ?', ['%'.mb_strtolower($busca).'%'])
                        ->orWhereRaw('lower(coalesce(razao_social, \'\')) like ?', ['%'.mb_strtolower($busca).'%'])
                        ->orWhereHas('usuarios', fn ($u) => $u->where('email', 'like', '%'.mb_strtolower($busca).'%'));
                    if ($cnpj !== '') {
                        $q->orWhere('cnpj', 'like', "%{$cnpj}%");
                    }
                });
            })
            ->when($filtros['situacao'] === 'ativas', fn ($q) => $q->where('ativa', true))
            ->when($filtros['situacao'] === 'suspensas', fn ($q) => $q->where('ativa', false))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $ids = $lojas->getCollection()->pluck('id');
        $vendas = DB::table('vendas')
            ->selectRaw('loja_id, count(*) as quantidade, sum(total) as valor')
            ->whereIn('loja_id', $ids)
            ->where('situacao', 'concluida')
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('loja_id')
            ->get()->keyBy('loja_id');
        $atrasos = DB::table('faturas')->selectRaw('loja_id, min(vencimento) as vencimento')
            ->whereIn('loja_id', $ids)->where('situacao', 'aberta')->where('vencimento', '<', now()->startOfDay())
            ->groupBy('loja_id')->pluck('vencimento', 'loja_id');
        $assinaturas = Assinatura::whereIn('loja_id', $ids)->get()->keyBy('loja_id');
        $acessos = DB::table('users')->selectRaw('loja_id, max(ultimo_acesso_em) as ultimo')
            ->whereIn('loja_id', $ids)->groupBy('loja_id')->pluck('ultimo', 'loja_id');

        $lojas->through(fn (Loja $l) => [
            ...$this->resumo($l),
            'usuarios' => $l->usuarios_count,
            'vendas30' => (int) ($vendas[$l->id]->quantidade ?? 0),
            'valor30' => (float) ($vendas[$l->id]->valor ?? 0),
            'cobranca' => $this->rotuloCobranca($assinaturas->get($l->id), $atrasos->get($l->id)),
            'ultimoAcesso' => $acessos->get($l->id) ? Carbon::parse($acessos->get($l->id))->format('d/m/Y H:i') : null,
        ]);

        return Inertia::render('plataforma/lojas/index', [
            'lojas' => $lojas,
            'filtros' => $filtros,
            'totais' => [
                'ativas' => Loja::where('ativa', true)->count(),
                'suspensas' => Loja::where('ativa', false)->count(),
                'novasNoMes' => Loja::where('created_at', '>=', now()->startOfMonth())->count(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('plataforma/lojas/create', [
            'planos' => array_map(fn (Plano $p) => [
                'valor' => $p->value,
                'rotulo' => $p->rotulo(),
                'preco' => (float) config("alinhavo.cobranca.precos.{$p->value}"),
            ], Plano::cases()),
            'inicioPadrao' => now()->addDays(config('alinhavo.cobranca.teste_dias'))->toDateString(),
        ]);
    }

    public function store(Request $request, NovaLoja $novaLoja): RedirectResponse
    {
        [$loja] = $novaLoja->criar($request->all(), $request->user('plataforma'));

        return to_route('plataforma.lojas.show', $loja)->with('sucesso', 'Loja cadastrada. Passe o e-mail e a senha para o administrador; ele troca a senha em Configurações › Senha.');
    }

    public function show(Loja $loja): Response
    {
        $loja->load(['assinatura', 'usuarios' => fn ($q) => $q->orderByDesc('perfil')->orderBy('name'), 'eventos.operador']);
        $certificado = DB::table('certificados')->where('loja_id', $loja->id)->first(['titular', 'valido_ate']);
        $conta = fn (string $tabela, ?callable $filtro = null) => tap(DB::table($tabela)->where('loja_id', $loja->id), fn ($q) => $filtro && $filtro($q))->count();

        return Inertia::render('plataforma/lojas/show', [
            'loja' => [
                ...$this->resumo($loja),
                'razaoSocial' => $loja->razao_social,
                'municipio' => $loja->municipio ? "{$loja->municipio}/{$loja->uf}" : null,
                'telefone' => $loja->telefone,
                'nfceAtiva' => (bool) $loja->nfce_ativa,
                'ambiente' => $loja->ambiente_sefaz === 1 ? 'Produção' : 'Homologação',
                'certificado' => $certificado ? [
                    'titular' => $certificado->titular,
                    'validoAte' => Carbon::parse($certificado->valido_ate)->format('d/m/Y'),
                    'vencido' => Carbon::parse($certificado->valido_ate)->isPast(),
                ] : null,
                'motivoSuspensao' => $loja->motivo_suspensao,
                'suspensaEm' => $loja->suspensa_em?->format('d/m/Y H:i'),
            ],
            'numeros' => [
                'produtos' => $conta('produtos'),
                'clientes' => $conta('clientes'),
                'vendas30' => $conta('vendas', fn ($q) => $q->where('situacao', 'concluida')->where('created_at', '>=', now()->subDays(30))),
                'notasEntrada' => $conta('notas_entrada'),
                'nfce' => $conta('notas_consumidor', fn ($q) => $q->where('situacao', 'autorizada')),
            ],
            'assinatura' => $loja->assinatura ? [
                'valorMensal' => (float) $loja->assinatura->valor_mensal,
                'diaVencimento' => $loja->assinatura->dia_vencimento,
                'inicioCobranca' => $loja->assinatura->inicio_cobranca->toDateString(),
                'situacao' => $loja->assinatura->situacao,
                'gratisAte' => $loja->assinatura->gratisAte()?->format('d/m/Y'),
            ] : null,
            'faturas' => Fatura::where('loja_id', $loja->id)->orderByDesc('vencimento')->limit(24)->get()->map->paraTela(),
            'cobranca' => [
                'gateway' => config('alinhavo.cobranca.gateway'),
                'carencia' => config('alinhavo.cobranca.carencia'),
                'precoPlano' => (float) config('alinhavo.cobranca.precos.'.$loja->plano->value),
                'suspensaPorCobranca' => $loja->suspensa_por === 'cobranca',
            ],
            'usuarios' => $loja->usuarios->map(fn (User $u) => [
                'id' => $u->id,
                'nome' => $u->name,
                'email' => $u->email,
                'perfil' => $u->perfil->rotulo(),
                'ativo' => $u->ativo,
                'ultimoAcesso' => $u->ultimo_acesso_em?->format('d/m/Y H:i'),
            ]),
            'eventos' => $loja->eventos->take(50)->map(fn (EventoPlataforma $e) => [
                'id' => $e->id,
                'acao' => $e->acao,
                'detalhe' => $e->detalhe,
                'quem' => $e->operador?->nome ?? 'Sistema',
                'quando' => $e->created_at->format('d/m/Y H:i'),
            ]),
        ]);
    }

    public function suspender(Request $request, Loja $loja, SituacaoLoja $situacao): RedirectResponse
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:255']], [], ['motivo' => 'motivo']);
        abort_unless($loja->ativa, 409, 'A loja já está suspensa.');

        $situacao->suspender($loja, $dados['motivo'], $request->user('plataforma'));

        return back()->with('sucesso', 'Loja suspensa. Ninguém dela consegue entrar até você reativar.');
    }

    public function reativar(Request $request, Loja $loja, SituacaoLoja $situacao): RedirectResponse
    {
        abort_if($loja->ativa, 409, 'A loja já está ativa.');

        $situacao->reativar($loja, $request->user('plataforma'));

        return back()->with('sucesso', 'Loja reativada.');
    }

    /** Suporte: define uma senha nova para alguém da loja que perdeu o acesso. */
    public function senhaUsuario(Request $request, Loja $loja, int $usuario): RedirectResponse
    {
        $alvo = User::where('loja_id', $loja->id)->findOrFail($usuario);
        $dados = $request->validate(['senha' => ['required', 'string', Password::min(8)]]);

        $alvo->forceFill(['password' => $dados['senha'], 'remember_token' => null])->save();
        EventoPlataforma::registrar($loja, 'senha redefinida', "Para {$alvo->email}", $request->user('plataforma'));

        return back()->with('sucesso', "Senha de {$alvo->name} trocada. Passe para a pessoa por um canal seguro.");
    }

    private function rotuloCobranca(?Assinatura $assinatura, ?string $vencidaDesde): array
    {
        if ($assinatura === null) {
            return ['tipo' => 'sem', 'rotulo' => 'Sem mensalidade'];
        }
        if ($assinatura->situacao === 'cancelada') {
            return ['tipo' => 'sem', 'rotulo' => 'Cancelada'];
        }
        if ($vencidaDesde !== null) {
            $dias = (int) Carbon::parse($vencidaDesde)->diffInDays(now()->startOfDay());

            return ['tipo' => 'atraso', 'rotulo' => $dias === 1 ? 'Vencida há 1 dia' : "Vencida há {$dias} dias"];
        }
        if ($gratis = $assinatura->gratisAte()) {
            return ['tipo' => 'teste', 'rotulo' => 'Grátis até '.$gratis->format('d/m')];
        }

        return ['tipo' => 'ok', 'rotulo' => 'Em dia'];
    }

    /**
     * @return array<string, mixed>
     */
    private function resumo(Loja $loja): array
    {
        return [
            'id' => $loja->id,
            'nome' => $loja->nome,
            'cnpj' => $loja->cnpj ? Documento::formatarCnpj($loja->cnpj) : null,
            'plano' => $loja->plano instanceof Plano ? $loja->plano->rotulo() : Plano::from($loja->plano)->rotulo(),
            'ativa' => $loja->ativa,
            'criadaEm' => $loja->created_at->format('d/m/Y'),
        ];
    }
}
