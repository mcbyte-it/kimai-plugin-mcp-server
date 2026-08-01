<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Entity\Tag;
use App\Entity\Timesheet;
use App\Repository\TagRepository;

final class TagApplier
{
    public function __construct(private readonly TagRepository $tagRepository)
    {
    }

    /**
     * Replaces the timesheet's tag set. Names that do not exist yet are created, matching
     * how Kimai's own UI treats tags.
     *
     * @param array<string> $names
     */
    public function replace(Timesheet $timesheet, array $names): void
    {
        foreach ($timesheet->getTags() as $existing) {
            $timesheet->removeTag($existing);
        }

        foreach ($names as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }

            $tag = $this->tagRepository->findTagByName($name);
            if ($tag === null) {
                $tag = new Tag();
                $tag->setName($name);
                $this->tagRepository->saveTag($tag);
            }

            $timesheet->addTag($tag);
        }
    }
}
