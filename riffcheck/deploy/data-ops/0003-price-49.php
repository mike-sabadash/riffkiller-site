<?php
// 01.12.2026: owner raised the price to $49 (lava.top product edited to $49 the same day).
rc_set_setting('price_cents', '4900');
return 'price_cents=' . rc_price_cents();
