<?php

declare(strict_types=1);

/**
 * Háromlépcső fordítási eredményt tároló adatosztály.
 */
final class TranslationResult
{
    public function __construct(
        public readonly string $step1RawTranslation,
        public readonly string $step2ImprovedTranslation,
        public readonly string $step3FinalTranslation,
    ) {}
}

/**
 * HuToEnTranslator
 *
 * GPT API segítségével három lépésben fordítja le a magyar szöveget angolra:
 *   1. lépés – Lefordítja a magyar szöveget angolra a lehető legjobban.
 *   2. lépés – Javítja a lefordított angol szöveget (nyelvtan, folyékonyság).
 *   3. lépés – Összehasonlítja az eredeti magyart és az angolt;
 *              ha komoly eltérést talál, kijavítja a végső fordítást.
 */
class HuToEnTranslator
{
    private const API_URL = 'https://api.openai.com/v1/chat/completions';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'gpt-4o',
        private readonly float  $temperature = 0.2,
    ) {
        if (empty($this->apiKey)) {
            throw new InvalidArgumentException('Az OPENAI_API_KEY nincs beállítva.');
        }
    }

    // ------------------------------------------------------------------ //
    //  Nyilvános belépési pont
    // ------------------------------------------------------------------ //

    /**
     * A teljes háromlépcső fordítási folyamat futtatása.
     *
     * @param  string $hungarianText  Lefordítandó magyar szöveg.
     * @return TranslationResult      Minden lépés eredményét tartalmazza.
     */
    public function translate(string $hungarianText): TranslationResult
    {
        $hungarianText = trim($hungarianText);

        if ($hungarianText === '') {
            throw new InvalidArgumentException('A bemeneti szöveg nem lehet üres.');
        }

        $step1 = $this->step1Translate($hungarianText);
        $step2 = $this->step2Improve($step1);
        $step3 = $this->step3CompareAndFix($hungarianText, $step2);

        return new TranslationResult($step1, $step2, $step3);
    }

    // ------------------------------------------------------------------ //
    //  Lépések
    // ------------------------------------------------------------------ //

    /**
     * 1. lépés – Magyar → Angol fordítás.
     */
    private function step1Translate(string $text): string
    {
        $systemPrompt = <<<'SYS'
You are a professional Hungarian-to-English translator.
Your only task is to translate the given Hungarian text into English as accurately, naturally, and completely as possible.
Preserve the original tone, style, and all details.
Return ONLY the translated text – no explanations, no comments, no extra content.
SYS;

        $userPrompt = "Hungarian text to translate:\n\n{$text}";

        return $this->callGpt($systemPrompt, $userPrompt);
    }

    /**
     * 2. lépés – A "Hunglish" stílus valódi irodalmi/könyv-stílusú angolra alakítása.
     */
    private function step2Improve(string $translatedText): string
    {
        $systemPrompt = <<<'SYS'
You are a literary English editor and native English author specializing in book translations.
The text you receive is a raw, literal translation from Hungarian — it is often stiff, overly formal, or follows Hungarian sentence structures that feel unnatural in English ("Hunglish" style).

Your task is to rewrite the text so that it reads as if it were originally written in English by a skilled author:
  - Replace Hungarian-style sentence structures with natural English rhythm and flow.
  - Vary sentence length and structure for literary quality.
  - Choose idiomatic, vivid English expressions over literal word-for-word equivalents.
  - Maintain the original register and tone (formal, informal, literary, etc.).
  - Preserve ALL original meaning, facts, names, and details — do not omit or invent anything.
  - Do NOT summarize, shorten, or expand the content.

Return ONLY the rewritten English text — no explanations, no comments, no notes.
SYS;

        $userPrompt = "Raw translated text to rewrite into natural English:\n\n{$translatedText}";

        return $this->callGpt($systemPrompt, $userPrompt);
    }

    /**
     * 3. lépés – Az eredeti magyar és az angol fordítás összehasonlítása,
     *            komoly eltérések esetén a fordítás kijavítása.
     */
    private function step3CompareAndFix(string $hungarianOriginal, string $englishTranslation): string
    {
        $systemPrompt = <<<'SYS'
You are a bilingual Hungarian-English translation reviewer.
Compare the Hungarian original and the English translation provided by the user.
Check for:
  - Missing or added information
  - Significant meaning shifts or mistranslations
  - Incorrect names, numbers, or facts

If you find serious discrepancies, return a corrected English translation that faithfully reflects the Hungarian original.
If the translation is accurate, return it unchanged.
Return ONLY the final English text – no explanations, no comments, no evaluation.
SYS;

        $userPrompt = <<<TEXT
Hungarian original:
{$hungarianOriginal}

English translation:
{$englishTranslation}
TEXT;

        return $this->callGpt($systemPrompt, $userPrompt);
    }

    // ------------------------------------------------------------------ //
    //  GPT API hívás
    // ------------------------------------------------------------------ //

    /**
     * Egy chat-completion kérés küldése az OpenAI API-nak.
     *
     * @throws RuntimeException  Ha a hálózati kérés vagy az API hibát jelez.
     */
    private function callGpt(string $systemPrompt, string $userPrompt): string
    {
        $payload = json_encode([
            'model'       => $this->model,
            'temperature' => $this->temperature,
            'messages'    => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user',   'content' => $userPrompt],
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $ch = curl_init(self::API_URL);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
            CURLOPT_TIMEOUT        => 60,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError !== '') {
            throw new RuntimeException("cURL hiba: {$curlError}");
        }

        if ($httpCode !== 200) {
            throw new RuntimeException("OpenAI API hiba (HTTP {$httpCode}): {$response}");
        }

        $data = json_decode($response, true, flags: JSON_THROW_ON_ERROR);

        return trim($data['choices'][0]['message']['content'] ?? '');
    }
}
