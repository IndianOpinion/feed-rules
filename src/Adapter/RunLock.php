<?php

declare(strict_types=1);

namespace IndianOpinion\FeedRules\Adapter;

/**
 * The core-feed run lock, held in one options row. The value is the expiry
 * time and a random token. Taking the lock is one insert that fails when the
 * row exists, so two runs cannot both take it. An expired lock is taken over
 * by deleting exactly the expired value and inserting again, so only one of
 * several takers wins. Release deletes only the value this run wrote, so a
 * run that overran its lock cannot remove the lock of the run that took over.
 */
final class RunLock
{
    private ?string $held = null;

    public function __construct(private readonly string $name, private readonly ?\wpdb $db = null)
    {
    }

    /**
     * Take the lock until $now + $ttl. True when taken.
     */
    public function acquire(int $now, int $ttl): bool
    {
        $value = ($now + $ttl) . ':' . bin2hex(random_bytes(8));
        if ($this->insertIfAbsent($value)) {
            $this->held = $value;
            return true;
        }
        $stored = $this->read();
        if ($stored !== null && (int) $stored < $now) {
            $this->deleteIfValue($stored);
            if ($this->insertIfAbsent($value)) {
                $this->held = $value;
                return true;
            }
        }
        return false;
    }

    /**
     * Release the lock if this instance still holds it.
     */
    public function release(): void
    {
        if ($this->held !== null) {
            $this->deleteIfValue($this->held);
            $this->held = null;
        }
    }

    private function insertIfAbsent(string $value): bool
    {
        if ($this->db === null) {
            // No database handle (outside WordPress): not atomic, but keeps the semantics.
            return get_option($this->name, null) === null && add_option($this->name, $value, '', false);
        }
        $done = $this->db->query($this->db->prepare(
            "INSERT IGNORE INTO {$this->db->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            $this->name,
            $value
        ));
        return $done === 1;
    }

    private function read(): ?string
    {
        if ($this->db === null) {
            $value = get_option($this->name, null);
            return is_string($value) ? $value : null;
        }
        $value = $this->db->get_var($this->db->prepare(
            "SELECT option_value FROM {$this->db->options} WHERE option_name = %s LIMIT 1",
            $this->name
        ));
        return is_string($value) ? $value : null;
    }

    private function deleteIfValue(string $value): void
    {
        if ($this->db === null) {
            if (get_option($this->name, null) === $value) {
                delete_option($this->name);
            }
            return;
        }
        $this->db->query($this->db->prepare(
            "DELETE FROM {$this->db->options} WHERE option_name = %s AND option_value = %s",
            $this->name,
            $value
        ));
    }
}
