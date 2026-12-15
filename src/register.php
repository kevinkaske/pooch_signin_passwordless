<?php
// Loaded by Composer: adds email links to pooch_signin's sign-in page
PoochSignin\Methods::register(new PoochSignin\Method('passwordless', 'Email link', '/passwordless/start', 'passwordless/_form'));
