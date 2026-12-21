<?php
// Cấu hình máy chủ - KHÔNG đưa khóa AI vào JavaScript hay HTML.
// Cách khuyến nghị: đặt biến môi trường GEMINI_API_KEY cho Apache/XAMPP.
const TC_CHAT_DB_HOST = '127.0.0.1';
const TC_CHAT_DB_NAME = 'thucongviet';
const TC_CHAT_DB_USER = 'root';
const TC_CHAT_DB_PASS = '';
define('TC_CHAT_GEMINI_KEY', getenv('GEMINI_API_KEY') ?: 'AQ.Ab8RN6KhoKuO2NawqLJd-THpYsX7ac3HoiEj9GpXMqrYFFQ1Tw');
define('TC_CHAT_GEMINI_MODEL', getenv('GEMINI_MODEL') ?: 'gemini-2.5-flash');
