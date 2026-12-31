<?php
/**
 * Deliberately lightweight - see 404.php for why: index.php?section=400
 * below already runs the full bootstrap to render the branded error page,
 * so doing that here too paid for every one of those queries twice.
 */
require('paths.php');
require(CONFIG.'config.php');
header("Location: ".$base_url."index.php?section=400");
exit();
?>