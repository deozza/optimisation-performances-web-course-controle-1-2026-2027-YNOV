<?php

namespace App\Entity;

use App\Repository\ModelesFilesRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ModelesFilesRepository::class)]
#[ORM\Index(name: 'idx_modeles_files_modeles_id', columns: ['modeles_id', 'directus_files_id'])]
#[ORM\Index(name: 'idx_modeles_files_directus_files_id', columns: ['directus_files_id'])]
class ModelesFiles
{
    #[ORM\Id]
    #[ORM\Column]
    private ?string $id = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $modeles_id = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $directus_files_id = null;

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getModelesId(): ?string
    {
        return $this->modeles_id;
    }

    public function setModelesId(string $modeles_id): static
    {
        $this->modeles_id = $modeles_id;

        return $this;
    }

    public function getDirectusFilesId(): ?string
    {
        return $this->directus_files_id;
    }

    public function setDirectusFilesId(string $directus_files_id): static
    {
        $this->directus_files_id = $directus_files_id;

        return $this;
    }
}
