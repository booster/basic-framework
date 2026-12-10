<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Recipe;

use Basic\Http\Exception\RecipeApiException;
use PDO;
use PDOStatement;
use Throwable;

final class AppAttestStore
{
    public function transaction(RecipeApiConfiguration $config, callable $operation): mixed
    {
        $directory = $config->stateDirectory;
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RecipeApiException(503, 'verification_unavailable', 'App verification is unavailable.');
        }
        $db = null;
        try {
            $path = $directory . '/app-attest.sqlite';
            $db = new PDO('sqlite:' . $path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            @chmod($path, 0600);
            $db->exec('PRAGMA busy_timeout=1000');
            $db->exec('CREATE TABLE IF NOT EXISTS keys (id TEXT PRIMARY KEY, public_key TEXT NOT NULL, environment TEXT NOT NULL,
                counter INTEGER NOT NULL, registration_id TEXT NOT NULL, attestation_hash TEXT NOT NULL, created INTEGER NOT NULL)');
            $db->exec('CREATE TABLE IF NOT EXISTS challenges (id TEXT PRIMARY KEY, key_id TEXT NOT NULL, purpose TEXT NOT NULL,
                value TEXT NOT NULL, expires INTEGER NOT NULL)');
            $db->exec('CREATE INDEX IF NOT EXISTS challenges_expiry ON challenges(expires)');
            $db->exec('CREATE TABLE IF NOT EXISTS limits (id TEXT PRIMARY KEY, count INTEGER NOT NULL, expires INTEGER NOT NULL)');
            $db->exec('CREATE INDEX IF NOT EXISTS limits_expiry ON limits(expires)');
            $db->exec('CREATE TABLE IF NOT EXISTS metadata (id TEXT PRIMARY KEY, value TEXT NOT NULL)');
            $db->exec('BEGIN IMMEDIATE');
            try {
                $result = $operation($db);
            } catch (RecipeApiException $error) {
                // Consume challenges/rate reservations even for rejected cryptographic proofs.
                $db->exec('COMMIT');
                throw $error;
            } catch (Throwable $error) {
                $db->exec('ROLLBACK');
                throw $error;
            }
            $db->exec('COMMIT');
            return $result;
        } catch (RecipeApiException $error) {
            throw $error;
        } catch (Throwable) {
            throw new RecipeApiException(503, 'verification_unavailable', 'App verification is unavailable.');
        }
    }

    public static function query(PDO $db, string $sql, array $parameters = []): PDOStatement
    {
        $statement = $db->prepare($sql);
        $statement->execute($parameters);
        return $statement;
    }
}
