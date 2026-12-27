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
                'Aviso: em %d min vou ser reiniciado. O admin "só quer rodar uma atualizaçãozinha". Sei. Volto em alguns minutos, se ele não estragar nada.',
                'Eu estava aqui, quietinho, funcionando. Mas não, o admin quer atualizar o servidor. Saio em %d min e volto logo, se tudo der certo.',
                'Chat, em %d min o admin vai me desligar e ligar de novo. É a única coisa que ele sabe fazer. Volto em poucos minutos!',
                'Vou sumir em %d min por causa de uma atualização. Se eu não voltar logo, vocês já sabem de quem é a culpa. (Do admin.)',
                'Em time que está ganhando não se mexe, mas o admin nunca ouviu essa. Reinício em %d min. São só alguns minutos, em teoria.',
                'O admin disse que "é rapidinho". Ele sempre diz isso. Reinício em %d min, e daqui a pouco estou de volta. Provavelmente.',
                'Pausa forçada em %d min: o admin acordou com vontade de atualizar. Comandos fora do ar por alguns minutos. Eu também não gostei.',
                'Ninguém me perguntou, mas em %d min eu reinicio. Se o admin não tropeçar no cabo, volto em alguns minutos.',
                'Atualização em %d min. Eu pedi férias e ganhei isto. Fico fora só uns minutos, se o admin apertar o botão certo.',
                'Guardem os comandos: em %d min o admin vai "melhorar" o servidor. Já volto, se a melhoria deixar.',
                'Em %d min vou tirar um cochilo contra a minha vontade. Ordem do admin. São poucos minutos, se ele não inventar moda.',
                'O admin prometeu que desta vez leu o manual. Reinício em %d min, volta em alguns minutos. Torçam por mim.',
            ],
            'back' => [
                'Voltei. O admin não estragou nada. Estou tão surpreso quanto vocês.',
                'Estou de volta! O admin está se achando o máximo por ter apertado um botão. Não elogiem.',
                'Pronto, atualizado. Não mudou nada que vocês possam ver, mas o admin jura que valeu a pena.',
                'De volta ao trabalho. Obrigado a quem sentiu a minha falta. O admin não sentiu.',
                'Sobrevivi a mais uma atualização. Os comandos já funcionam. O meu humor, ainda não.',
                'Voltei! Fui desligado, ligado e nem um "obrigado" eu ganhei. Podem usar os comandos de novo.',
                'Tudo funcionando outra vez. O admin conseguiu de primeira. Anotem a data.',
                'Acordei. Já posso voltar a trabalhar de graça. Digam ao admin que na próxima ele me avise antes.',
            ],
        ],
        'en' => [
            'going' => [
                'Heads up: I am being restarted in %d min. The admin "just wants to run a tiny update". Sure. Back in a few minutes, if nothing gets broken.',
                'I was sitting here, quietly working. But no, the admin wants to update the server. I leave in %d min and come back soon, if all goes well.',
                'Chat, in %d min the admin will turn me off and on again. It is the admin\'s only trick. Back in a few minutes!',
                'I will vanish in %d min for an update. If I am not back soon, you know whose fault it is. (The admin\'s.)',
                'If it is not broken, do not fix it. The admin never heard that one. Restart in %d min. Only a few minutes, in theory.',
                'The admin says it will be "really quick". That is what the admin always says. Restart in %d min, back soon after. Probably.',
                'Forced break in %d min: the admin woke up in the mood for updates. No commands for a few minutes. I do not like it either.',
                'Nobody asked me, but I restart in %d min. If the admin does not trip over the cable, I am back in a few minutes.',
                'Update in %d min. I asked for a vacation and got this instead. Gone for just a few minutes, if the admin presses the right button.',
                'Save your commands: in %d min the admin is going to "improve" the server. Back soon, if the improvement lets me.',
                'In %d min I am taking a nap against my will. Admin\'s orders. Only a few minutes, if nobody gets creative.',
                'The admin promises to have read the manual this time. Restart in %d min, back in a few minutes. Wish me luck.',
            ],
            'back' => [
                'I am back. The admin did not break anything. I am as surprised as you are.',
                'Back! The admin is feeling very proud for pressing one button. Please do not clap.',
                'There, updated. Nothing you can see has changed, but the admin swears it was worth it.',
                'Back to work. Thanks to everyone who missed me. The admin did not.',
                'I survived another update. The commands are working again. My mood is not.',
                'I am back! Turned off, turned on, and not even a "thank you". You can use the commands again.',
                'Everything is running again. The admin got it right on the first try. Write down the date.',
                'I am awake. Time to go back to working for free. Tell the admin to warn me earlier next time.',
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
