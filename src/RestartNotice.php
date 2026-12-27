<?php
declare(strict_types=1);

/**
 * What the chat bot says in the channels live now when the server is
 * about to restart, once it is back, or when it was called off: one phrase at random for each
 * channel, in the streamer's language. The channels warned are
 * remembered, so only those hear what came of it.
 */
final class RestartNotice
{
    private const REMEMBERED = 'restart_notice.warned';

    /** @var array<string, array{going:list<string>, back:list<string>, cancelled:list<string>}> by language; %d is the minutes left */
    public const PHRASES = [
        'pt-BR' => [
            'going' => [
                'Vou sair do ar em %d min: o admin vai mexer no servidor. Sim, ele. De novo. Se eu não voltar em alguns minutos, foi um prazer conhecer vocês.',
                'Em %d min vou ser desligado e reiniciado pelo admin. Já deixei meu testamento salvo, porque backup ele não faz. Volto em alguns minutos, se der.',
                'Vou reiniciar em %d min. O admin disse que são só alguns minutos. Ele também disse isso da última vez. Me abracem.',
                'Fico fora do ar em %d min porque o admin vai "só atualizar uma coisinha". As palavras mais assustadoras que um bot pode ouvir. Volto em alguns minutos, em tese.',
                'Vou reiniciar em %d min e volto em alguns minutos. O admin garantiu que testou antes. Eu vi o teste. Ele fechou os olhos e apertou Enter.',
                'Vou sair do ar em %d min, por alguns minutos, se o admin não apagar nada importante. Se eu voltar falando em russo, a culpa é dele.',
                'Em %d min o admin me desliga. Ligar de novo é a parte que me preocupa. Deve levar só alguns minutos.',
                'Vou reiniciar em %d min e fico fora alguns minutos. O admin está com aquela cara de quem tem um plano. Eu conheço os planos dele. Que os servidores nos protejam.',
                'Vou sair do ar em %d min para uma atualização. Perguntei ao admin qual era o plano B e ele perguntou o que é um plano B. Volto em alguns minutos. Talvez.',
                'Em %d min eu saio do ar. O admin está pesquisando "como reiniciar servidor" neste momento. Rezem por mim, são só alguns minutos.',
                'Vou reiniciar em %d min e volto em alguns minutos. O admin prometeu que desta vez nada vai quebrar. Guardem esta mensagem como prova.',
                'Vou ser desligado em %d min. Eu pedi um adulto responsável e me mandaram o admin. Se der certo, volto em alguns minutos. Se der.',
            ],
            'back' => [
                'Voltei. Contei os meus arquivos duas vezes e parece que o admin não apagou nada. Ainda.',
                'Estou de volta! O admin conseguiu. Eu tinha apostado contra e perdi dinheiro.',
                'Voltei inteiro. Não sei como. O admin também não.',
                'Funcionou de primeira, e isso só me deixa mais desconfiado. Os comandos voltaram. Vou ficar de olho nele.',
                'Sobrevivi ao admin mais uma vez. Os comandos já funcionam. Se algo estiver estranho, vocês sabem para quem olhar.',
                'De volta! O admin já está dizendo que foi fácil. Eu vi o suor.',
                'Atualização concluída sem incêndio. É um recorde pessoal do admin. Podem usar os comandos.',
                'Voltei. O admin quer que eu diga que correu tudo bem. Pisquei duas vezes, mas vocês não viram.',
            ],
            'cancelled' => [
                'Alarme falso: não vou mais reiniciar. O admin desistiu. É a decisão mais sensata que eu já vi dele.',
                'Reinício cancelado, continuo no ar. O admin olhou para o botão, o botão olhou para o admin, e o botão venceu.',
                'Podem ficar tranquilos, não vou mais sair do ar. O admin mudou de ideia. Vou aproveitar enquanto dura.',
            ],
        ],
        'en' => [
            'going' => [
                'I am going offline in %d min: the admin is going to touch the server. Yes, that admin. Again. If I am not back in a few minutes, it was nice knowing you.',
                'In %d min the admin shuts me down and restarts me. I have already saved my will, because the admin does not do backups. Back in a few minutes, hopefully.',
                'I am restarting in %d min. The admin says it is only a few minutes. The admin also said that last time. Somebody hold me.',
                'I go offline in %d min because the admin will "just update one little thing". The scariest words a bot can hear. Back in a few minutes, in theory.',
                'I am restarting in %d min, back in a few minutes. The admin swears it was tested. I saw the test. It was closing both eyes and pressing Enter.',
                'I am going offline in %d min, for a few minutes, if the admin does not delete anything important. If I come back speaking Russian, you know who to blame.',
                'In %d min the admin turns me off. Turning me on again is the part that worries me. It should only take a few minutes.',
                'I am restarting in %d min and will be gone a few minutes. The admin has that look of someone with a plan. I know those plans. May the servers protect us.',
                'I am going offline in %d min for an update. I asked the admin about plan B and the answer was "what is a plan B?". Back in a few minutes. Maybe.',
                'I go offline in %d min. The admin is searching for "how to restart a server" as we speak. Pray for me, it is only a few minutes.',
                'I am restarting in %d min, back in a few minutes. The admin promised that nothing breaks this time. Keep this message as evidence.',
                'I am being shut down in %d min. I asked for a responsible adult and they sent the admin. If it works, I am back in a few minutes. If.',
            ],
            'back' => [
                'I am back. I counted my files twice and it seems the admin did not delete anything. Yet.',
                'Back! The admin did it. I had bet against it and lost money.',
                'I am back in one piece. I do not know how. Neither does the admin.',
                'It worked on the first try, which only makes me more suspicious. Commands are back. I am keeping an eye on the admin.',
                'I survived the admin once more. The commands are working. If anything looks strange, you know who to look at.',
                'Back! The admin is already saying it was easy. I saw the sweat.',
                'Update finished without a fire. That is a personal record for the admin. You can use the commands.',
                'I am back. The admin wants me to say that everything went well. I blinked twice, but you could not see it.',
            ],
            'cancelled' => [
                'False alarm: I am not restarting after all. The admin gave up. It is the wisest decision I have seen from that admin.',
                'Restart cancelled, I am staying online. The admin stared at the button, the button stared back, and the button won.',
                'Relax, I am not going offline anymore. The admin had a change of mind. I will enjoy it while it lasts.',
            ],
        ],
    ];

    /**
     * The channels live now where the bot can speak and what it would say
     * in each; no phrase repeats while there are others left.
     *
     * @return list<array{user_id:int, name:string, locale:string, text:string}>
     */
    public static function plan(string $which, int $minutes = 0): array
    {
        $only = $which !== 'going' ? array_map('intval', json_decode((string) Settings::get(self::REMEMBERED, '[]'), true) ?: []) : null;
        $rows = Database::connection()->query(
            "SELECT u.id, u.username, u.locale FROM twitch_connections tc JOIN users u ON u.id = tc.user_id
              WHERE tc.is_live AND u.is_active ORDER BY u.id"
        )->fetchAll();
        $left = [];
        $plan = [];

        foreach ($rows as $row) {
            if (($only !== null && !in_array((int) $row['id'], $only, true)) || !ChatBot::canPost((int) $row['id'])) {
                continue;
            }

            $locale = isset(self::PHRASES[$row['locale']]) ? $row['locale'] : 'en';

            if (($left[$locale] ?? []) === []) {
                $left[$locale] = self::PHRASES[$locale][$which];
                shuffle($left[$locale]);
            }

            $text   = array_pop($left[$locale]);
            $plan[] = ['user_id' => (int) $row['id'], 'name' => (string) $row['username'], 'locale' => $locale, 'text' => $which === 'going' ? sprintf($text, $minutes) : $text];
        }

        return $plan;
    }

    /**
     * Says it. A channel that fails is skipped; the warned ones are noted
     * before anything is said, so none is left without news.
     *
     * @param list<array{user_id:int, text:string}> $plan plan()
     * @return int the channels it was said in
     */
    public static function send(string $which, array $plan): int
    {
        if ($which === 'going') {
            Settings::set(self::REMEMBERED, (string) json_encode(array_column($plan, 'user_id')), null);
        }

        $said = 0;

        foreach ($plan as $p) {
            try {
                ChatBot::post($p['user_id'], $p['text']);
                $said++;
            } catch (UserError $e) {
                ErrorLog::note('Restart notice for user ' . $p['user_id'] . ': ' . $e->getMessage());
            }
        }

        if ($which !== 'going') {
            Settings::set(self::REMEMBERED, '[]', null);
        }

        return $said;
    }
}
