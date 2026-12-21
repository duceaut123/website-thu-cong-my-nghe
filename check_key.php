<?php
$key = getenv('GEMINI_API_KEY');

echo $key
    ? "OK: PHP đã nhận được Gemini API Key"
    : "Chưa nhận được Gemini API Key";