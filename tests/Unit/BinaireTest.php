<?php

namespace Tests\Unit;

use App\Support\Binaire;
use Illuminate\Database\Query\Expression;
use Tests\TestCase;

class BinaireTest extends TestCase
{
    public function test_format_hex_bytea(): void
    {
        // Un JPEG commence par 0xFF 0xD8 : invalide en UTF-8, d'où le 22021 sur PostgreSQL.
        $this->assertSame("'\\xffd8ffe0'::bytea", Binaire::hexBytea("\xff\xd8\xff\xe0"));
        $this->assertSame("'\\x00'::bytea", Binaire::hexBytea("\x00"));
    }

    public function test_null_reste_null(): void
    {
        $this->assertNull(Binaire::pourColonneBinaire(null));
    }

    public function test_sur_sqlite_la_chaine_brute_est_conservee(): void
    {
        // La suite tourne sur sqlite : le pilote reçoit la chaîne telle quelle.
        $this->assertSame('sqlite', config('database.connections.'.config('database.default').'.driver'));
        $octets = "\xff\xd8\xff\xe0";
        $this->assertSame($octets, Binaire::pourColonneBinaire($octets));
    }

    public function test_sur_pgsql_les_octets_sont_encodes_en_hex_bytea(): void
    {
        $defaut = config('database.default');
        config(['database.connections.binaire_pgsql' => ['driver' => 'pgsql', 'host' => '127.0.0.1']]);
        config(['database.default' => 'binaire_pgsql']);
        try {
            $v = Binaire::pourColonneBinaire("\xff\xd8");
            $this->assertInstanceOf(Expression::class, $v);
            $this->assertSame("'\\xffd8'::bytea", $v->getValue(new \Illuminate\Database\Query\Grammars\Grammar));
        } finally {
            config(['database.default' => $defaut]);
        }
    }
}
