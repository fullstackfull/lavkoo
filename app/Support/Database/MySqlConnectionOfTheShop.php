<?php

namespace App\Support\Database;

use Illuminate\Database\MySqlConnection;

final class MySqlConnectionOfTheShop extends MySqlConnection
{
    public function getSchemaBuilder(): SchemaBuilderThatKeepsNoPicture
    {
        if ($this->schemaGrammar === null) {
            $this->useDefaultSchemaGrammar();
        }

        return new SchemaBuilderThatKeepsNoPicture($this);
    }
}
