<?php
declare(strict_types=1);

/**
 * What the chat bot says in the channels live now when the server is
 * about to restart, and once it is back: one phrase at random for each
 * channel, in the streamer's language. The channels warned are
 * remembered, so only those hear that it is back.
 */
final class RestartNotice
{
    private const REMEMBERED = 'restart_notice.warned';

    /** @var array<string, array{going:list<string>, back:list<string>}> by language; %d is the minutes left */
    public const PHRASES = [
        'pt-BR' => [
            'going' => [
                'Aviso: em %d min o admin vai mexer no servidor. Sim, ele. De novo. Se eu não voltar em alguns minutos, foi um prazer conhecer vocês.',
                'Em %d min vou ser reiniciado pelo admin. Já escrevi meu testamento e escondi onde ele não mexe.',
                'O admin disse que são só alguns minutos. Ele também disse isso da última vez. Reinício em %d min. Me abracem.',
                'Em %d min o admin vai "só atualizar uma coisinha". As palavras mais assustadoras que um bot pode ouvir. Volto em alguns minutos, em tese.',
                'Reinício em %d min. O admin garantiu que testou antes. Eu vi o teste. Ele fechou os olhos e apertou Enter.',
                'Chat, se eu voltar falando em russo, a culpa é do admin. Reinício em %d min, uns minutos fora, se ele não apagar nada importante.',
                'Em %d min o admin me desliga. Ligar de novo é a parte que me preocupa. Deve levar só alguns minutos.',
                'O admin está com aquela cara de quem tem um plano. Eu conheço os planos dele. Reinício em %d min, e que os servidores nos protejam.',
                'Atualização em %d min. Perguntei ao admin qual era o plano B e ele perguntou o que é um plano B. Volto em alguns minutos. Talvez.',
                'Em %d min eu saio do ar. O admin está pesquisando "como reiniciar servidor" neste momento. Rezem por mim, são só alguns minutos.',
                'O admin prometeu que desta vez nada vai quebrar. Guardem esta mensagem como prova. Reinício em %d min, volta em alguns minutos.',
                'Reinício em %d min. Eu pedi um adulto responsável e me mandaram o admin. Se der certo, volto em alguns minutos. Se der.',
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
        ],
        'en' => [
            'going' => [
                'Heads up: in %d min the admin is going to touch the server. Yes, that admin. Again. If I am not back in a few minutes, it was nice knowing you.',
                'In %d min the admin restarts me. I have already written my will and hidden it where the admin never looks.',
                'The admin says it is only a few minutes. The admin also said that last time. Restart in %d min. Somebody hold me.',
                'In %d min the admin will "just update one little thing". The scariest words a bot can hear. Back in a few minutes, in theory.',
                'Restart in %d min. The admin swears it was tested. I saw the test. It was closing both eyes and pressing Enter.',
                'Chat, if I come back speaking Russian, blame the admin. Restart in %d min, gone a few minutes, if nothing important gets deleted.',
                'In %d min the admin turns me off. Turning me on again is the part that worries me. It should only take a few minutes.',
                'The admin has that look of someone with a plan. I know those plans. Restart in %d min, and may the servers protect us.',
                'Update in %d min. I asked the admin about plan B and the answer was "what is a plan B?". Back in a few minutes. Maybe.',
                'I go offline in %d min. The admin is searching for "how to restart a server" as we speak. Pray for me, it is only a few minutes.',
                'The admin promised that nothing breaks this time. Keep this message as evidence. Restart in %d min, back in a few minutes.',
                'Restart in %d min. I asked for a responsible adult and they sent the admin. If it works, I am back in a few minutes. If.',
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
        $only = $which === 'back' ? array_map('intval', json_decode((string) Settings::get(self::REMEMBERED, '[]'), true) ?: []) : null;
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

    /** @param list<array{user_id:int, text:string}> $plan plan() */
    public static function send(string $which, array $plan): void
    {
        foreach ($plan as $p) {
            ChatBot::post($p['user_id'], $p['text']);
        }

        Settings::set(self::REMEMBERED, $which === 'going' ? (string) json_encode(array_column($plan, 'user_id')) : '[]', null);
    }
}
