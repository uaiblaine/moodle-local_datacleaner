# The userid fields core leaves NULL for a group's override or an unattributed step are guesses again.
s/^ +'(?:assign_overrides|lesson_overrides|quiz_overrides|question_attempt_steps)' => \['userid'\],\n//mg;
