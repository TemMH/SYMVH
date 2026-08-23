<?php

declare(strict_types=1);


namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Video
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    public int $id {
        get {
            return $this->id;
        }
    }


    public function __construct(
        #[ORM\Column(type: 'string', length: 255)]
        public string $title {
            get {
                return $this->title;
            }
            set {
                $this->title = $value;
            }
        }
    )
    {}

}
