/*
 * This file is part of the Austral Form Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import AustralAntispam from "./AustralAntispam.js";

if (!customElements.get("austral-antispam")) {
  customElements.define("austral-antispam", AustralAntispam);
}

export default AustralAntispam;
