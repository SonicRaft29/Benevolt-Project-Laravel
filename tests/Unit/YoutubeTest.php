<?php

namespace Tests\Unit;

use App\Support\Youtube;
use PHPUnit\Framework\TestCase;

class YoutubeTest extends TestCase
{
    public function test_les_formats_youtube_sont_reconnus(): void
    {
        foreach (['https://www.youtube.com/watch?v=M7lc1UVf-VE&t=30', 'https://youtu.be/M7lc1UVf-VE?si=test',
            'https://m.youtube.com/watch?v=M7lc1UVf-VE', 'https://youtube.com/shorts/M7lc1UVf-VE',
            'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE', 'https://youtube.com/live/M7lc1UVf-VE'] as $lien) {
            $this->assertSame('M7lc1UVf-VE', Youtube::identifiant($lien));
        }
    }

    public function test_aucun_html_ni_hote_trompeur_nest_accepte(): void
    {
        foreach ([null, '', '<iframe src="https://youtube.com/embed/M7lc1UVf-VE"></iframe>', 'javascript:alert(1)',
            'https://youtube.com.example.org/watch?v=M7lc1UVf-VE', 'https://youtube.com@evil.example/watch?v=M7lc1UVf-VE',
            'https://www.youtube.com/watch?v[]=M7lc1UVf-VE', 'https://youtu.be/invalide', 'https://youtu.be/M7lc1UVf-VE/autre',
            'https://www.youtube.com:9999/watch?v=M7lc1UVf-VE', 'https://evil.example/M7lc1UVf-VE'] as $lien) {
            $this->assertNull(Youtube::identifiant($lien));
        }
    }
}
