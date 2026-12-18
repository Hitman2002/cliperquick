<?php

namespace App;

enum ClipType: string
{
    case Kickoff = 'kickoff';
    case Goal = 'goal';
    case Penalty = 'penalty';
    case Foul = 'foul';
    case BigChance = 'big_chance';
    case Chance = 'chance';
    case Card = 'card';
    case Save = 'save';
    case DisallowedGoal = 'disallowed_goal';
    case ShotOffTarget = 'shot_off_target';
    case ShotBlocked = 'shot_blocked';
    case Var = 'var';
    case RedCard = 'red_card';
    case ScoreChange = 'score_change';
    case PenaltyAwarded = 'penalty_awarded';
    case PenaltyKick = 'penalty_kick';
    case PenaltyMissed = 'penalty_missed';
    case PenaltyShootout = 'penalty_shootout';
    case YellowRedCard = 'yellow_red_card';
    case PossibleGoal = 'possible_goal';
    case ShotOnTarget = 'shot_on_target';
    case ShotSaved = 'shot_saved';
    case GoalPreventedBy = 'goal_prevented_by';
    case VideoAssistantReferee = 'video_assistant_referee';
    case VideoAssistantRefereeOver = 'video_assistant_referee_over';
    case PossibleDecisionToVar = 'possible_decision_to_var';
    case DecisionToVar = 'decision_to_var';
    case DecisionToVarOver = 'decision_to_var_over';
    case CanceledDecisionToVar = 'canceled_decision_to_var';
    case YellowCard = 'yellow_card';
    case Offside = 'offside';
    case CornerKick = 'corner_kick';
    case FreeKick = 'free_kick';
    case Substitution = 'substitution';
    case Injury = 'injury';
    case InjuryReturn = 'injury_return';
    case PlayerBackFromInjury = 'player_back_from_injury';
    case Cross = 'cross';
    case Dribble = 'dribble';
    case Tackle = 'tackle';
    case Interception = 'interception';
    case Pass = 'pass';
    case ThrowIn = 'throw_in';
    case GoalKick = 'goal_kick';
    case MatchStarted = 'match_started';
    case PeriodStart = 'period_start';
    case BreakStart = 'break_start';
    case InjuryTimeShown = 'injury_time_shown';
    case PeriodScore = 'period_score';
    case WaterBreakStart = 'water_break_start';
    case WaterBreakEnd = 'water_break_end';
    case MatchEnded = 'match_ended';
    case Point = 'point';
    case ThreePointer = 'three_pointer';
    case FreeThrow = 'free_throw';
    case Assist = 'assist';
    case Rebound = 'rebound';
    case Block = 'block';
    case BigChanceReplay = 'big_chance_replay';
    case ChanceReplay = 'chance_replay';
    case GoalReplay = 'goal_replay';
    case PenaltyReplay = 'penalty_replay';
    case PenaltyMissedReplay = 'penalty_missed_replay';
    case OwnGoal = 'own_goal';
    case OwnGoalReplay = 'own_goal_replay';
    case Replay = 'replay';
    case DisallowedGoalReplay = 'disallowed_goal_replay';
    case RedCardVarDecision = 'red_card_var_decision';
    case DisallowedGoalVarDecision = 'disallowed_goal_var_decision';
    case GoalAwardedVarDecision = 'goal_awarded_var_decision';
    case PenaltyDisallowedVarDecision = 'penalty_disallowed_var_decision';
    case PenaltyAwardedVarDecision = 'penalty_awarded_var_decision';
    case YellowCardVarDecision = 'yellow_card_var_decision';
    case VarReplay = 'var_replay';
    case OtherInteresting = 'other_interesting';
    case YellowCardReplay = 'yellow_card_replay';
    case RedCardReplay = 'red_card_replay';
    case StartingLineup1 = 'starting_lineup_1';
    case StartingLineup2 = 'starting_lineup_2';
    case Choreography = 'choreography';
    case EndFirstHalf = 'end_first_half';
    case StartExtraTime = 'start_extra_time';
    case ShortGoal = 'short_goal';
    case ShortGoalReplay = 'short_goal_replay';
    case ShortGoalDisallowed = 'short_goal_disallowed';
    case ShortGoalDisallowedReplay = 'short_goal_disallowed_replay';
    case LongGoal = 'long_goal';

    /** @return list<self> */
    public static function operatorTypes(Sport $sport): array
    {
        if ($sport === Sport::Basketball) {
            return self::forSport($sport);
        }

        return collect([
            ...self::forSport($sport),
            self::Kickoff, self::BigChance, self::BigChanceReplay, self::Chance, self::ChanceReplay,
            self::Goal, self::GoalReplay, self::Penalty, self::PenaltyReplay,
            self::PenaltyMissed, self::PenaltyMissedReplay, self::OwnGoal, self::OwnGoalReplay,
            self::Var, self::Replay, self::DisallowedGoal, self::DisallowedGoalReplay,
            self::RedCardVarDecision, self::DisallowedGoalVarDecision, self::GoalAwardedVarDecision,
            self::PenaltyDisallowedVarDecision, self::PenaltyAwardedVarDecision,
            self::YellowCardVarDecision, self::VarReplay, self::Pass, self::Dribble,
            self::Cross, self::Tackle, self::Interception, self::OtherInteresting,
            self::YellowCard, self::YellowCardReplay, self::RedCard, self::RedCardReplay,
            self::Assist, self::StartingLineup1, self::StartingLineup2, self::Choreography,
            self::Substitution, self::MatchEnded, self::Save, self::EndFirstHalf,
            self::StartExtraTime, self::ShortGoal, self::ShortGoalReplay,
            self::ShortGoalDisallowed, self::ShortGoalDisallowedReplay, self::LongGoal,
        ])->unique(fn (self $type): string => $type->value)->values()->all();
    }

    /**
     * @return list<self>
     */
    public static function forSport(Sport $sport): array
    {
        return match ($sport) {
            Sport::Football => [
                self::ScoreChange,
                self::PenaltyAwarded,
                self::PenaltyKick,
                self::PenaltyMissed,
                self::PenaltyShootout,
                self::RedCard,
                self::YellowRedCard,
                self::PossibleGoal,
                self::ShotOnTarget,
                self::ShotSaved,
                self::Save,
                self::GoalPreventedBy,
                self::ShotOffTarget,
                self::VideoAssistantReferee,
                self::VideoAssistantRefereeOver,
                self::PossibleDecisionToVar,
                self::DecisionToVar,
                self::DecisionToVarOver,
                self::CanceledDecisionToVar,
                self::YellowCard,
                self::Foul,
                self::Offside,
                self::CornerKick,
                self::FreeKick,
                self::Substitution,
                self::Injury,
                self::InjuryReturn,
                self::PlayerBackFromInjury,
                self::Cross,
                self::Dribble,
                self::Tackle,
                self::Interception,
                self::Pass,
                self::ThrowIn,
                self::GoalKick,
                self::MatchStarted,
                self::PeriodStart,
                self::BreakStart,
                self::InjuryTimeShown,
                self::PeriodScore,
                self::WaterBreakStart,
                self::WaterBreakEnd,
                self::MatchEnded,
                self::Kickoff,
                self::Goal,
                self::Penalty,
                self::BigChance,
                self::Chance,
                self::Card,
                self::DisallowedGoal,
                self::ShotBlocked,
                self::Var,
            ],
            Sport::Basketball => [self::Point, self::ThreePointer, self::FreeThrow, self::Foul, self::Assist, self::Rebound, self::Block],
        };
    }

    /**
     * @return list<self>
     */
    public static function forMimirTest(): array
    {
        $legacyTypes = [
            self::Kickoff, self::Goal, self::Penalty, self::BigChance, self::Chance,
            self::Card, self::DisallowedGoal, self::ShotBlocked, self::Var,
        ];

        return array_values(array_filter(
            self::forSport(Sport::Football),
            fn (self $type): bool => ! in_array($type, $legacyTypes, true),
        ));
    }

    public function label(): string
    {
        return match ($this) {
            self::Kickoff => 'Start of the match',
            self::Goal => 'Goal',
            self::Penalty => 'Penalty',
            self::Foul => 'Faul',
            self::BigChance => 'Velika šansa',
            self::Chance => 'Chance',
            self::Card => 'Karton (stari tip)',
            self::Save => 'Goalkeeper save',
            self::DisallowedGoal => 'Goal Disallowed',
            self::ShotOffTarget => 'Šut van okvira',
            self::ShotBlocked => 'Blokiran šut (stari tip)',
            self::Var => 'VAR',
            self::RedCard => 'Red Card',
            self::ScoreChange => 'Gol',
            self::PenaltyAwarded => 'Dosuđen penal',
            self::PenaltyKick => 'Izveden penal',
            self::PenaltyMissed => 'Penalty missed',
            self::PenaltyShootout => 'Penal u seriji',
            self::YellowRedCard => 'Drugi žuti karton',
            self::PossibleGoal => 'Mogući gol ili velika šansa',
            self::ShotOnTarget => 'Šut u okvir',
            self::ShotSaved => 'Odbranjen šut',
            self::GoalPreventedBy => 'Sprečen gol',
            self::VideoAssistantReferee => 'Početak VAR provere',
            self::VideoAssistantRefereeOver => 'Kraj VAR provere',
            self::PossibleDecisionToVar => 'Moguća VAR provera',
            self::DecisionToVar => 'VAR pregled',
            self::DecisionToVarOver => 'Kraj VAR pregleda',
            self::CanceledDecisionToVar => 'Otkazan VAR pregled',
            self::YellowCard => 'Yellow Card',
            self::Offside => 'Ofsajd',
            self::CornerKick => 'Korner',
            self::FreeKick => 'Slobodan udarac',
            self::Substitution => 'Substitution',
            self::Injury => 'Povreda igrača',
            self::InjuryReturn => 'Povratak posle povrede',
            self::PlayerBackFromInjury => 'Igrač se vratio posle povrede',
            self::Cross => 'Cross',
            self::Dribble => 'Dribbling',
            self::Tackle => 'Tackle',
            self::Interception => 'Interception',
            self::Pass => 'Pass',
            self::ThrowIn => 'Aut',
            self::GoalKick => 'Gol aut',
            self::MatchStarted => 'Početak utakmice',
            self::PeriodStart => 'Početak poluvremena',
            self::BreakStart => 'Početak pauze',
            self::InjuryTimeShown => 'Prikazana nadoknada vremena',
            self::PeriodScore => 'Rezultat na kraju poluvremena',
            self::WaterBreakStart => 'Početak pauze za vodu',
            self::WaterBreakEnd => 'Kraj pauze za vodu',
            self::MatchEnded => 'End of the match',
            self::Point => 'Poen',
            self::ThreePointer => 'Trojka',
            self::FreeThrow => 'Slobodno bacanje',
            self::Assist => 'Asistencija',
            self::Rebound => 'Skok',
            self::Block => 'Blokada',
            self::BigChanceReplay => 'Big chance (replay)',
            self::ChanceReplay => 'Chance (replay)',
            self::GoalReplay => 'Goal (replay)',
            self::PenaltyReplay => 'Penalty (replay)',
            self::PenaltyMissedReplay => 'Penalty missed (replay)',
            self::OwnGoal => 'Own goal',
            self::OwnGoalReplay => 'Own goal (replay)',
            self::Replay => 'Replay',
            self::DisallowedGoalReplay => 'Goal Disallowed (replay)',
            self::RedCardVarDecision => 'Red Card (VAR decision)',
            self::DisallowedGoalVarDecision => 'Goal Disallowed (VAR decision)',
            self::GoalAwardedVarDecision => 'Goal Awarded (VAR decision)',
            self::PenaltyDisallowedVarDecision => 'Penalty Disallowed (VAR decision)',
            self::PenaltyAwardedVarDecision => 'Penalty Awarded (VAR decision)',
            self::YellowCardVarDecision => 'Yellow Card (VAR decision)',
            self::VarReplay => 'VAR (Replay)',
            self::OtherInteresting => 'Other (Interesting)',
            self::YellowCardReplay => 'Yellow Card (Replay)',
            self::RedCardReplay => 'Red Card (Replay)',
            self::StartingLineup1 => 'Starting lineup 1',
            self::StartingLineup2 => 'Starting lineup 2',
            self::Choreography => 'Choreography',
            self::EndFirstHalf => 'End of the first half',
            self::StartExtraTime => 'Start of the ET',
            self::ShortGoal => 'Short Goal',
            self::ShortGoalReplay => 'Short Goal (Replay)',
            self::ShortGoalDisallowed => 'Short Goal Disallowed',
            self::ShortGoalDisallowedReplay => 'Short Goal Disallowed (Replay)',
            self::LongGoal => 'Long Goal',
        };
    }
}
