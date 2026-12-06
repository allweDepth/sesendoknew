<?php
require_once __DIR__.'/../Core/DB.php';
require_once __DIR__.'/UserSubActivityAssignments.php';
/** Assignment boundary shared by contract details, files, RAB and procurement. */
final class ContractAssignmentAccessDenied extends RuntimeException {}

final class ContractAccessService
{
    public static function condition(array $user,string $alias='k',string $flag='dapat_lihat'):array
    {
        return UserSubActivityAssignments::condition($user, $alias, $flag);
    }
    public static function canInput(array $user,array $contract):bool
    {
        try{self::assert($user,$contract,'dapat_input');return true;}catch(ContractAssignmentAccessDenied $e){return false;}
    }
    public static function assert(array $user,array $contract,string $flag='dapat_lihat'):void
    {
        if (!UserSubActivityAssignments::isScoped($user)) return;
        $context = array_replace($user, array_intersect_key($contract, array_flip(['kd_wilayah','kd_opd','tahun'])));
        $allowed = UserSubActivityAssignments::userScope($context) === UserSubActivityAssignments::userScope($user + $context)
            && (new UserSubActivityAssignments(DB::getInstance()))->permits($context, (string)($contract['kd_sub_keg'] ?? ''), $flag);
        if(!$allowed)throw new ContractAssignmentAccessDenied($flag==='dapat_input'?'Anda tidak memiliki izin input untuk sub kegiatan kontrak ini.':'Kontrak tidak termasuk sub kegiatan yang ditugaskan kepada pengguna.');
    }
}
