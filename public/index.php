<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/HuToEnTranslator.php';

// --------------------------------------------------------- //
//  Fordítás futtatása POST kérés esetén
// --------------------------------------------------------- //
$result      = null;
$error       = null;
$inputText   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $inputText = trim($_POST['hungarian_text'] ?? '');

    if ($inputText === '') {
        $error = 'Kérlek, adj meg egy lefordítandó szöveget!';
    } else {
        try {
            $apiKey     = getenv('OPENAI_API_KEY') ?: '';
            $translator = new HuToEnTranslator(
                apiKey:      $apiKey,
                step1Config: new StepConfig(
                    model:       getenv('STEP1_MODEL')       ?: 'gpt-4o',
                    temperature: (float)(getenv('STEP1_TEMPERATURE') ?: 0.1),
                ),
                step2Config: new StepConfig(
                    model:       getenv('STEP2_MODEL')       ?: 'gpt-5',
                    temperature: (float)(getenv('STEP2_TEMPERATURE') ?: 0.4),
                ),
                step3Config: new StepConfig(
                    model:       getenv('STEP3_MODEL')       ?: 'o3',
                    temperature: (float)(getenv('STEP3_TEMPERATURE') ?: 1),
                ),
            );
            $result     = $translator->translate($inputText);
        } catch (Throwable $e) {
            $error = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        }
    }
}

// --------------------------------------------------------- //
//  HTML kimenet
// --------------------------------------------------------- //

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HuToEn – Magyar–Angol fordító (GPT)</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: system-ui, sans-serif;
            background: #f4f6fb;
            color: #1a1a2e;
            padding: 2rem 1rem;
        }

        h1 {
            text-align: center;
            font-size: 1.8rem;
            margin-bottom: 2rem;
            color: #2563eb;
        }

        .container {
            max-width: 860px;
            margin: 0 auto;
        }

        .card {
            background: #fff;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 2px 12px rgba(0,0,0,.08);
            margin-bottom: 1.5rem;
        }

        label {
            display: block;
            font-weight: 600;
            margin-bottom: .5rem;
        }

        textarea {
            width: 100%;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: .75rem 1rem;
            font-size: 1rem;
            resize: vertical;
            min-height: 130px;
            font-family: inherit;
            color: inherit;
        }

        textarea:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37,99,235,.15);
        }

        button[type=submit] {
            display: inline-block;
            margin-top: 1rem;
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: .75rem 2rem;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background .2s;
        }

        button[type=submit]:hover { background: #1d4ed8; }
        button[type=submit]:disabled { background: #93c5fd; cursor: not-allowed; }

        .error {
            background: #fee2e2;
            border-left: 4px solid #ef4444;
            border-radius: 8px;
            padding: 1rem 1.25rem;
            color: #b91c1c;
            margin-bottom: 1.5rem;
        }

        .step-badge {
            display: inline-block;
            background: #2563eb;
            color: #fff;
            border-radius: 50%;
            width: 1.6rem;
            height: 1.6rem;
            text-align: center;
            line-height: 1.6rem;
            font-size: .85rem;
            font-weight: 700;
            margin-right: .5rem;
            flex-shrink: 0;
        }

        .step-title {
            display: flex;
            align-items: center;
            font-weight: 700;
            font-size: 1rem;
            margin-bottom: .75rem;
            color: #1e3a8a;
        }

        .step-body {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: .85rem 1rem;
            white-space: pre-wrap;
            line-height: 1.7;
            font-size: .97rem;
        }

        .final-badge .step-badge { background: #16a34a; }
        .final-badge .step-title { color: #14532d; }
    </style>
</head>
<body>
<div class="container">
    <h1>🇭🇺 → 🇬🇧 &nbsp; HuToEn Fordító</h1>

    <div class="card">
        <form method="post" onsubmit="this.querySelector('button').disabled=true">
            <label for="hungarian_text">Magyar szöveg</label>
            <textarea
                id="hungarian_text"
                name="hungarian_text"
                placeholder="Ide írd be a lefordítandó magyar szöveget…"
                autofocus
            ><?= e($inputText) ?></textarea>
            <button type="submit">Fordítás indítása ▶</button>
        </form>
    </div>

    <?php if ($error): ?>
        <div class="error">⚠ <?= $error ?></div>
    <?php endif; ?>

    <?php if ($result): ?>

        <div class="card">
            <div class="step-title">
                <span class="step-badge">1</span>
                Nyers fordítás (Magyar → Angol)
            </div>
            <div class="step-body"><?= e($result->step1RawTranslation) ?></div>
        </div>

        <div class="card">
            <div class="step-title">
                <span class="step-badge">2</span>
                Javított angol szöveg
            </div>
            <div class="step-body"><?= e($result->step2ImprovedTranslation) ?></div>
        </div>

        <div class="card final-badge">
            <div class="step-title">
                <span class="step-badge">3</span>
                Végső fordítás (összehasonlítás után)
            </div>
            <div class="step-body"><?= e($result->step3FinalTranslation) ?></div>
        </div>

    <?php endif; ?>
</div>
</body>
</html>
