<?php

class BlockedWord extends Entity
{
    /** @var string */
    public $word;

    /** @var string contains|whole */
    public $matchType = 'whole';

    /** @var int|null null = global list */
    public $userID;

    /** @var int|bool */
    public $enabled = 1;

    /**
     * @var User|null
     */
    public $user;

    public static $relations = [
        "User" => ["ID", "userID"]
    ];

    public function __construct()
    {
        $this->user = new User();
    }

    public function getWord(): string
    {
        return (string)$this->word;
    }

    public function setWord(string $word): void
    {
        $this->word = $word;
    }

    public function getMatchType(): string
    {
        return $this->matchType === 'contains' ? 'contains' : 'whole';
    }

    public function setMatchType(string $matchType): void
    {
        $this->matchType = $matchType === 'contains' ? 'contains' : 'whole';
    }

    public function getUserID(): ?int
    {
        if ($this->userID === null || $this->userID === '') {
            return null;
        }
        return (int)$this->userID;
    }

    public function setUserID(?int $userID): void
    {
        $this->userID = $userID;
    }

    public function isEnabled(): bool
    {
        return (int)$this->enabled === 1;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled ? 1 : 0;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): void
    {
        $this->user = $user;
    }
}
