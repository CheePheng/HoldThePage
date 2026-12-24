<?php

namespace App\Pictures;

/** What the second model saw in a picture. */
final readonly class Seen
{
    public function __construct(
        public int $cats,
        public ?Coat $coat,
        public bool $writing,
        public bool $people,
        public bool $bodyIsRight,
    ) {}

    /** The first thing that is wrong with it, or null when the picture can be used. */
    public function problem(Coat $wanted): ?string
    {
        return match (true) {
            $this->cats === 0 => 'There is no cat in the picture',
            $this->cats > 1 => "There are {$this->cats} cats in the picture, and the shop has one",
            $this->people => 'There is a person in the picture',
            $this->writing => 'There is writing in the picture',
            ! $this->bodyIsRight => 'Something is wrong with the cat’s body',
            $this->coat === null || ! $wanted->looksLike($this->coat) => 'It looks like '.($this->coat->value ?? 'another cat').", and the shop cat is {$wanted->value}",
            default => null,
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['cats' => $this->cats, 'coat' => $this->coat?->value, 'writing' => $this->writing, 'people' => $this->people, 'body_is_right' => $this->bodyIsRight];
    }
}
