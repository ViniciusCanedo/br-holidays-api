<?php

function removeAccents($string) {
    $map = [
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
        'Á' => 'A', 'À' => 'A', 'Ã' => 'A', 'Â' => 'A', 'Ä' => 'A',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
        'Ó' => 'O', 'Ò' => 'O', 'Õ' => 'O', 'Ô' => 'O', 'Ö' => 'O',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
        'ý' => 'y', 'ÿ' => 'y', 'Ý' => 'Y',
        'ñ' => 'n', 'Ñ' => 'N',
        'ç' => 'c', 'Ç' => 'C'
    ];
    return strtr($string, $map);
}

function validateInput($city, $state, $year) {
    if (!preg_match('/^[a-zA-Z_]+$/', $city)) {
        throw new InvalidArgumentException('Formato de cidade inválido');
    }

    if (!preg_match('/^[a-zA-Z]{2}$/', $state)) {
        throw new InvalidArgumentException('Formato de estado inválido');
    }

    $year = (int)$year;
    if ($year < 2000 || $year > 2100) {
        throw new InvalidArgumentException('Ano inválido');
    }

    return [$city, $state, $year];
}

function getHolidays(string $snake_case_city, string $state, int $year): array {
    try {
        [$snake_case_city, $state, $year] = validateInput($snake_case_city, $state, $year);

        $city = ucwords(str_replace('_', ' ', $snake_case_city));
        $url = "https://www.feriados.com.br/feriados-" . $snake_case_city . "-" . strtolower($state) . ".php?ano=" . $year;

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => true, 
            CURLOPT_SSL_VERIFYHOST => 2,   
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
            CURLOPT_TIMEOUT => 10, 
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
        ]);

        $html = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if (curl_errno($ch)) {
            throw new Exception('Erro na requisição');
        }

        if ($httpCode !== 200) {
            throw new Exception('Cidade não encontrada');
        }

        curl_close($ch);
        
        $holidays = [];
        $dom = new DOMDocument();

        @$dom->loadHTML('<?xml encoding="UTF-8"?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        
        $xpath = new DOMXPath($dom);
        $query = "//div[contains(@id, 'Feriados')]";
        $divs = $xpath->query($query);
        
        foreach ($divs as $div) {
            $id = $div->getAttribute('id');

            if (removeAccents($id) === "Feriados " . strtoupper(removeAccents($city)) . " $year") {
                $items = $div->getElementsByTagName('li');
                
                foreach ($items as $item) {
                    $spans = $item->getElementsByTagName('span');
                    
                    foreach ($spans as $span) {
                        if ($span->hasAttribute('class') && 
                            (
                                $span->getAttribute('class') === 'style_lista_feriados' ||
                                $span->getAttribute('class') === 'style_lista_facultativos'
                            )
                        ) {
                            $text = trim($span->textContent);
                            
                            if (preg_match('/^(\d{2}\/\d{2}\/\d{4})\s*-\s*(.+)$/', $text, $matches)) {
                                $date = explode('/', $matches[1]);
                                $date = $date[2] . '-' . $date[1] . '-' . $date[0];
                                $name = trim($matches[2]);
                                
                                $holidays[] = [
                                    'date' => $date,
                                    'name' => $name
                                ];
                            }
                        }
                    }
                }
                break;
            }
        }
        
        return $holidays;
    } catch (Exception $e) {
        return ['error' => true, 'message' => $e->getMessage()];
    }
}

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');

if (!isset($_GET['city']) || !isset($_GET['state']) || !isset($_GET['year'])) {
    http_response_code(400);
    die(json_encode([
        'error' => true,
        'message' => 'Parâmetros obrigatórios não fornecidos',
        'params' => [
            'city' => $_GET['city'] ?? null,
            'state' => $_GET['state'] ?? null,
            'year' => $_GET['year'] ?? null
        ]
    ]));
}

echo json_encode(getHolidays($_GET['city'], $_GET['state'], $_GET['year']));