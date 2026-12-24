# The userid fields core leaves NULL for a group's override are guesses again.
s/^ +'(?:assign_overrides|lesson_overrides|quiz_overrides)' => \['userid'\],\n//mg;
