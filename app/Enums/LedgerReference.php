<?php

namespace App\Enums;

enum LedgerReference: string
{
    case DEPOSIT = 'deposit';
    case DEPOSITBONUS = 'deposit_bonus';
    case WITHDRAWAL = 'withdrawal';
    // case LOCKEDBALANCE = 'locked_balance';
    case INVESTMENT_PROFIT = 'investment_profit';
    case BOT_INVESTMENT = 'bot_investment';
    case BOT_INVESTMENT_COMPLETED = 'bot_investment_completed';
    case BOT_INVESTMENT_STOPPED = 'bot_investment_stopped';
    case BOT_TERMINATION = 'bot_termination';
    case BOT_TERMINATION_FEE = 'bot_termination_fee';
    case LICENSE_PURCHASE = 'license_purchase';
    case LICENSE_UPGRADE = 'license_upgrade';
    case ReferralBonus = 'referral_bonus';
    case RANKBONUS = 'rank_bonus';
    case RESIDUALBONUS = 'residual_bonus';
    case PROFITTRANSFER = 'profit_transfer';
    case REFERRALBONUSTRANSFER = 'referral_bonus_transfer';
    case REINVESTMENT = 'reinvestment';
    case MATCHINGDEPOSITBONUS = 'matching_deposit_bonus';
    case MATCHING_BONUS_REMOVED = 'matching_bonus_removed';
    case CARD_PREORDER = 'card_preorder';
    case CARD_PREORDER_REFUND = 'card_preorder_refund';
    case CARD_TOPUP = 'card_topup';
    case CARD_WITHDRAWAL = 'card_withdrawal';
    case CARD_PAYMENT_CREDIT = 'card_payment_credit';
}
