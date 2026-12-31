<?php
/**
 * Deliberately lightweight: Apache's ErrorDocument sends every request for a
 * nonexistent path here, including flood/scanner traffic that will never
 * correspond to a real page. index.php?section=404 below already runs the
 * full bootstrap (DB connection, session, preference/contest_info queries)
 * to render the branded not-found page, so doing that here too paid for
 * every one of those queries twice per 404. All that's actually needed is
 * $base_url, which config.php computes from $_SERVER alone - no queries.
 * The redirect target is built entirely from server-controlled values (no
 * user input), so sanitizing it (as prep_redirect_link() does) is unneeded.
 */
require('paths.php');
require(CONFIG.'config.php');
header("Location: ".$base_url."index.php?section=404");
exit();
?>