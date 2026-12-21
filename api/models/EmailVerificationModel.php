<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

//---------------------------------------------------------------------------
/**
 * Handles email verification tokens (see docs/AUTH_HARDENING.md). Only the SHA-256 hash of a token is stored.
 */
class EmailVerificationModel
{
  private PDO $db;

  //---------------------------------------------------------------------------
  /**
   * Constructor.
   *
   * @param PDO $db The database connection
   */
  public function __construct(PDO $db)
  {
    $this->db = $db;
  }

  //---------------------------------------------------------------------------
  /**
   * Creates a verification token for a user and invalidates the user's earlier ones.
   *
   * @param int $userId   The user id
   * @param int $lifetime Lifetime in seconds
   *
   * @return string The token (not stored in clear text)
   */
  public function create(int $userId, int $lifetime): string
  {
    $this->db->exec("DELETE FROM email_verifications WHERE expires_at < NOW()");
    $this->db->prepare("DELETE FROM email_verifications WHERE user_id = :user_id")->execute(['user_id' => $userId]);

    $token = bin2hex(random_bytes(32));
    // The lifetime is an internal constant: an inlined integer avoids a quoted placeholder inside INTERVAL
    $seconds = max(60, $lifetime);
    $this->db->prepare(
      "INSERT INTO email_verifications (user_id, token_hash, expires_at)
       VALUES (:user_id, :hash, DATE_ADD(NOW(), INTERVAL $seconds SECOND))"
    )->execute(['user_id' => $userId, 'hash' => hash('sha256', $token)]);

    return $token;
  }

  //---------------------------------------------------------------------------
  /**
   * Returns the user id of a valid (existing and not expired) token.
   *
   * @param string $token The token from the verification link
   *
   * @return int|null The user id or null
   */
  public function findUserId(string $token): ?int
  {
    $stmt = $this->db->prepare("SELECT user_id FROM email_verifications WHERE token_hash = :hash AND expires_at > NOW()");
    $stmt->execute(['hash' => hash('sha256', $token)]);
    $id = $stmt->fetchColumn();

    return $id === false ? null : (int)$id;
  }

  //---------------------------------------------------------------------------
  /**
   * Marks the email address of a user as verified and consumes the user's tokens. The caller records the audit entry
   * in the same transaction.
   *
   * @param int $userId The user id
   *
   * @return void
   */
  public function complete(int $userId): void
  {
    $own = !$this->db->inTransaction();
    if ($own) {
      $this->db->beginTransaction();
    }
    try {
      $this->db->prepare("UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = :id")
        ->execute(['id' => $userId]);
      $this->db->prepare("DELETE FROM email_verifications WHERE user_id = :id")->execute(['id' => $userId]);
      if ($own) {
        $this->db->commit();
      }
    } catch (\Throwable $e) {
      if ($own && $this->db->inTransaction()) {
        $this->db->rollBack();
      }
      throw $e;
    }
  }
}
