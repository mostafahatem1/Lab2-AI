<?php

require 'vendor/autoload.php';

use Dotenv\Dotenv;
use Smalot\PdfParser\Parser;
use GuzzleHttp\Client;

try {
    $dotenv = Dotenv::createImmutable(__DIR__);
    $dotenv->load();
} catch (Exception $e) {
}

function splitText($text, $chunkSize = 500, $chunkOverlap = 50) {
    $textLength = strlen($text);
    if ($textLength <= $chunkSize) {
        return [$text];
    }

    $chunks = [];
    $start = 0;

    while ($start < $textLength) {
        $end = $start + $chunkSize;
        if ($end < $textLength) {
            $lookAhead = strpos($text, ' ', $end);
            if ($lookAhead !== false && $lookAhead - $end < 50) {
                $end = $lookAhead;
            } else {
                $lookBack = strrpos(substr($text, $start, $chunkSize), ' ');
                if ($lookBack !== false) {
                    $end = $start + $lookBack;
                }
            }
        }
        $chunk = substr($text, $start, $end - $start);
        $chunks[] = trim($chunk);
        $start = $end - $chunkOverlap;
        if ($start >= $end) {
            $start = $end;
        }
    }

    return $chunks;
}

function cosineSimilarity($vecA, $vecB) {
    if (count($vecA) !== count($vecB)) {
        return 0;
    }

    $dotProduct = 0;
    $magnitudeA = 0;
    $magnitudeB = 0;

    foreach ($vecA as $i => $val) {
        $dotProduct += $val * $vecB[$i];
        $magnitudeA += $val * $val;
        $magnitudeB += $vecB[$i] * $vecB[$i];
    }

    $magnitudeA = sqrt($magnitudeA);
    $magnitudeB = sqrt($magnitudeB);

    if ($magnitudeA * $magnitudeB == 0) {
        return 0;
    }

    return $dotProduct / ($magnitudeA * $magnitudeB);
}

function getEmbedding($client, $apiKey, $text) {
    $embeddingModel = "text-embedding-004";
    $response = $client->post("https://generativelanguage.googleapis.com/v1beta/models/$embeddingModel:embedContent?key=$apiKey", [
        'headers' => ['Content-Type' => 'application/json'],
        'json' => [
            'model' => "models/$embeddingModel",
            'content' => [
                'parts' => [['text' => $text]]
            ]
        ]
    ]);
    
    $data = json_decode($response->getBody(), true);
    return $data['embedding']['values'] ?? [];
}

function extractSkillsFromCV() {
    $pdfPath = "./CV-Mostafa-Hatem.pdf";
    echo "Reading PDF...\n";
    try {
        $parser = new Parser();
        $pdf = $parser->parseFile($pdfPath);
        $pdfText = $pdf->getText();
        echo "PDF loaded successfully\n\n";
    } catch (Exception $e) {
        fwrite(STDERR, "Error parsing PDF: " . $e->getMessage() . "\n");
        return;
    }
    $apiKey = $_ENV['API_KEY'] ?? '';
    $modelName = "gemini-2.5-flash"; 
    $client = new Client([
        'verify' => false 
    ]);

    echo "Splitting text into chunks...\n";
    $chunks = splitText($pdfText, 500, 50);
    echo "Generated " . count($chunks) . " chunks.\n\n";

    echo "Creating embeddings for chunks...\n";
    $chunkEmbeddings = [];
    foreach ($chunks as $index => $chunk) {
        echo "Embedding chunk " . ($index + 1) . "/" . count($chunks) . "\r";
        $vector = getEmbedding($client, $apiKey, $chunk);
        $chunkEmbeddings[] = [
            'text' => $chunk,
            'vector' => $vector
        ];
    }
    echo "\n";

    $question = "List all skills?";
    echo "Getting query embedding for: '$question'...\n";
    $queryVector = getEmbedding($client, $apiKey, $question);

    echo "Calculating similarities...\n";
    foreach ($chunkEmbeddings as &$item) {
        $item['similarity'] = cosineSimilarity($queryVector, $item['vector']);
    }
    unset($item);

    usort($chunkEmbeddings, function($a, $b) {
        return $b['similarity'] <=> $a['similarity'];
    });

    $topChunks = array_slice($chunkEmbeddings, 0, 3);
    $contextText = "";
    foreach ($topChunks as $top) {
        $contextText .= $top['text'] . "\n\n";
    }

    $promptText = "Based on the following context from a CV, list ALL the skills mentioned. Be comprehensive and include technical skills, soft skills, programming languages, frameworks, tools, and any other competencies.\n\n" .
                  "Context:\n" . $contextText . "\n\n" .
                  "Question: " . $question . "\n\n" .
                  "Answer: Please provide a complete list of all skills found in the context.";

    echo "Generating answer...\n";

    try {
        $response = $client->post("https://generativelanguage.googleapis.com/v1beta/models/$modelName:generateContent?key=$apiKey", [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $promptText]
                        ]
                    ]
                ],
                'generationConfig' => [
                    'temperature' => 0.3,
                    'maxOutputTokens' => 4096
                ]
            ]
        ]);

        $body = json_decode($response->getBody(), true);
        $answer = $body['candidates'][0]['content']['parts'][0]['text'] ?? "No response content found.";
        echo str_repeat("=", 80) . "\n";
        echo "Question: $question\n";
        echo str_repeat("=", 80) . "\n";
        echo $answer . "\n";
        echo str_repeat("=", 80) . "\n";
    } catch (Exception $e) {
        fwrite(STDERR, "API Request Error: " . $e->getMessage() . "\n");
    }
}

extractSkillsFromCV();