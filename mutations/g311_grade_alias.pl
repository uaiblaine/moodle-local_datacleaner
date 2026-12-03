# Any field named grade is taken for a reference to grade_grades.
my $from = q~            case 'context':
                $checks[] = 'parentcontext';~;
my $to = q~            case 'grade_grades':
                $checks[] = 'grade';
                break;
            case 'context':
                $checks[] = 'parentcontext';~;
s/\Q$from\E/$to/s;
