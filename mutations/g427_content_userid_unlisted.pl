# The userid fields core leaves at 0 for a team, a collaborative wiki or a guest are guesses again (LE-1).
s/^ +'(?:assign_submission|wiki_subwikis|feedback_completed|feedback_completedtmp)' => \['userid'\],\n//mg;
