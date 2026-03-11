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
 * Egy lépés konfigurációja: modell + temperature.
 */
final class StepConfig
{
    public function __construct(
        public readonly string $model,
        public readonly float  $temperature = 0.2,
    ) {}
}

/**
 * HuToEnTranslator
 *
 * GPT API segítségével három lépésben fordítja le a magyar szöveget angolra:
 *   1. lépés – Nyers fordítás (gpt-4o): lehető legpontosabb magyar → angol.
 *   2. lépés – Irodalmi átírás (gpt-4.5): Hunglish → természetes, könyv-stílusú angol.
 *   3. lépés – Összehasonlítás + korrekció (gpt-4.5): komoly eltérés esetén javítás.
 *
 * Minden lépés modellje és temperature-je külön-külön beállítható a StepConfig osztállyal.
 */
class HuToEnTranslator
{
    private const API_URL = 'https://api.openai.com/v1/chat/completions';

    private StepConfig $step1Config;
    private StepConfig $step2Config;
    private StepConfig $step3Config;

    /**
     * @param string          $apiKey       OpenAI API kulcs.
     * @param StepConfig|null $step1Config  1. lépés beállításai (alapért.: gpt-4o, temp 0.1).
     * @param StepConfig|null $step2Config  2. lépés beállításai (alapért.: gpt-4.5, temp 0.4).
     * @param StepConfig|null $step3Config  3. lépés beállításai (alapért.: gpt-4.5, temp 0.1).
     */
    public function __construct(
        private readonly string $apiKey,
        ?StepConfig $step1Config = null,
        ?StepConfig $step2Config = null,
        ?StepConfig $step3Config = null,
    ) {
        if (empty($this->apiKey)) {
            throw new InvalidArgumentException('Az OPENAI_API_KEY nincs beállítva.');
        }

        // Alapértelmezett modellek lépésenként
        $this->step1Config = $step1Config ?? new StepConfig(model: 'gpt-4o', temperature: 0.1);
        $this->step2Config = $step2Config ?? new StepConfig(model: 'gpt-5',  temperature: 0.4);
        $this->step3Config = $step3Config ?? new StepConfig(model: 'o3',     temperature: 1);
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
        $step2 = $this->step2LiteraryRewrite($step1);
        $step3 = $this->step3CompareAndFix($hungarianText, $step2);

        return new TranslationResult($step1, $step2, $step3);
    }

    // ------------------------------------------------------------------ //
    //  Lépések
    // ------------------------------------------------------------------ //

    /**
     * 1. lépés – Magyar → Angol pontos nyers fordítás.
     */
    private function step1Translate(string $text): string
    {
        $systemPrompt = <<<'SYS'
You are a professional Hungarian-to-English translator.
Your only task is to translate the given Hungarian text into English as accurately and completely as possible.
Preserve all details, names, numbers, and the original tone.
Return ONLY the translated text – no explanations, no comments, no extra content.
SYS;

        $userPrompt = "Hungarian text to translate:\n\n{$text}";

        return $this->callGpt($systemPrompt, $userPrompt, $this->step1Config);
    }

    /**
     * 2. lépés – Hunglish → természetes, irodalmi könyv-stílusú angol átírás.
     */
    private function step2LiteraryRewrite(string $translatedText): string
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

        $userPrompt = "Raw translated text to rewrite into natural literary English:\n\n{$translatedText}";

        return $this->callGpt($systemPrompt, $userPrompt, $this->step2Config);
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

If you find serious discrepancies, return a corrected English translation that faithfully reflects the Hungarian original while preserving natural literary English style.
If the translation is accurate, return it unchanged.
Return ONLY the final English text – no explanations, no comments, no evaluation.
SYS;

        $userPrompt = <<<TEXT
Hungarian original:
{$hungarianOriginal}

English translation:
{$englishTranslation}
TEXT;

        return $this->callGpt($systemPrompt, $userPrompt, $this->step3Config);
    }

    // ------------------------------------------------------------------ //
    //  GPT API hívás
    // ------------------------------------------------------------------ //

    /**
     * Az o1/o3/gpt-5 modellek nem támogatnak egyedi temperature értéket.
     * Ezekhez a paramétert teljesen el kell hagyni a payload-ból.
     */
    private function supportsTemperature(string $model): bool
    {
        // o1, o1-mini, o3, o3-mini, gpt-5 stb. csak az alapértelmezett (1) értéket fogadják el
        return !preg_match('/^(o\d|gpt-5)/i', $model);
    }

    /**
     * Egy chat-completion kérés küldése az OpenAI API-nak.
     *
     * @throws RuntimeException  Ha a hálózati kérés vagy az API hibát jelez.
     */
    private function callGpt(string $systemPrompt, string $userPrompt, StepConfig $config): string
    {
        $body = [
            'model'    => $config->model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user',   'content' => $userPrompt],
            ],
        ];

        if ($this->supportsTemperature($config->model)) {
            $body['temperature'] = $config->temperature;
        }

        $payload = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $ch = curl_init(self::API_URL);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
            CURLOPT_TIMEOUT        => 120,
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
