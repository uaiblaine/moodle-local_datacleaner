# The members of individual conversations stay.
my $from = q~        ['message_conversation_members', "conversationid IN (SELECT id FROM {message_conversations}
                                                 WHERE COALESCE(component, '') = '')"],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
