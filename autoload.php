<?php

/**
 * Class map for Kirby's F::loadClasses(). Keys are lowercase class names,
 * values are paths relative to the plugin root. tests/AutoloadTest.php checks the
 * map against src/.
 */

return [
	'sayamaapps\\monban\\cleanup' => 'src/Cleanup.php',
	'sayamaapps\\monban\\guard' => 'src/Guard.php',
	'sayamaapps\\monban\\lock' => 'src/Lock.php',
	'sayamaapps\\monban\\options' => 'src/Options.php',
	'sayamaapps\\monban\\puzzle' => 'src/Puzzle.php',
	'sayamaapps\\monban\\review' => 'src/Review.php',
	'sayamaapps\\monban\\throttle' => 'src/Throttle.php',
];
