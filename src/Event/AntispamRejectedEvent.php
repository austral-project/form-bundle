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

namespace Austral\FormBundle\Event;

use Austral\FormBundle\Antispam\AntispamLayer;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Antispam Rejected Event: antispam.rejected.
 *
 * It holds nothing of what was submitted, and the IP is masked.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AntispamRejectedEvent extends Event
{
  /**
   * AntispamRejectedEvent constructor
   *
   * @param string             $form  Name of the form, or the block prefix of its type when it has no name
   * @param AntispamLayer      $layer Layer that refused the submission
   * @param string|null        $ip    IP of the visitor without its last byte (IPv6: its last 8 bytes), null when unknown
   * @param \DateTimeImmutable $date
   */
  public function __construct(
    private readonly string $form,
    private readonly AntispamLayer $layer,
    private readonly ?string $ip,
    private readonly \DateTimeImmutable $date,
  ) {
  }

  /**
   * getForm
   *
   * @return string
   */
  public function getForm(): string
  {
    return $this->form;
  }

  /**
   * getLayer
   *
   * @return AntispamLayer
   */
  public function getLayer(): AntispamLayer
  {
    return $this->layer;
  }

  /**
   * getIp
   *
   * @return string|null
   */
  public function getIp(): ?string
  {
    return $this->ip;
  }

  /**
   * getDate
   *
   * @return \DateTimeImmutable
   */
  public function getDate(): \DateTimeImmutable
  {
    return $this->date;
  }
}
