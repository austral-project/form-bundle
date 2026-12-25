<?php

/*
 * This file is part of the Austral Form Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\FormBundle\Tests\Fixtures;

/**
 * Entity as make:entity writes it: nullable properties, setters that refuse null for the columns that are not nullable.
 */
class Ticket
{
  /**
   * @var string|null
   */
  private ?string $title = null;

  /**
   * @var int|null
   */
  private ?int $position = null;

  /**
   * @var \DateTime|null
   */
  private ?\DateTime $openedAt = null;

  /**
   * @var string|null
   */
  private ?string $status = null;

  /**
   * @var string|null
   */
  private ?string $comment = null;

  /**
   * getTitle
   *
   * @return string|null
   */
  public function getTitle(): ?string
  {
    return $this->title;
  }

  /**
   * setTitle
   *
   * @param string $title
   *
   * @return $this
   */
  public function setTitle(string $title): static
  {
    $this->title = $title;

    return $this;
  }

  /**
   * getPosition
   *
   * @return int|null
   */
  public function getPosition(): ?int
  {
    return $this->position;
  }

  /**
   * setPosition
   *
   * @param int $position
   *
   * @return $this
   */
  public function setPosition(int $position): static
  {
    $this->position = $position;

    return $this;
  }

  /**
   * getOpenedAt
   *
   * @return \DateTime|null
   */
  public function getOpenedAt(): ?\DateTime
  {
    return $this->openedAt;
  }

  /**
   * setOpenedAt
   *
   * @param \DateTime $openedAt
   *
   * @return $this
   */
  public function setOpenedAt(\DateTime $openedAt): static
  {
    $this->openedAt = $openedAt;

    return $this;
  }

  /**
   * getStatus
   *
   * @return string|null
   */
  public function getStatus(): ?string
  {
    return $this->status;
  }

  /**
   * setStatus
   *
   * @param string $status
   *
   * @return $this
   */
  public function setStatus(string $status): static
  {
    $this->status = $status;

    return $this;
  }

  /**
   * getComment
   *
   * @return string|null
   */
  public function getComment(): ?string
  {
    return $this->comment;
  }

  /**
   * setComment
   *
   * @param string|null $comment
   *
   * @return $this
   */
  public function setComment(?string $comment): static
  {
    $this->comment = $comment;

    return $this;
  }
}
