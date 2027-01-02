<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

use RuntimeException;

/**
 * Durable, non-autoloaded reservations in the current site's options table.
 * Only this ledger is written via SQL. The native WordPress post API handles
 * posts and metadata. Do not use add_option's upsert or object-cache locks:
 * a unique index on option_name is our atomic acquisition primitive.
 * Reservations are never expired/reclaimed automatically, even after a crash.
 */
final class DraftWriteLedger {
    private const PREFIX='_classic_avada_mcp_draft_v1_';

    public static function key(string $plan_hash):string {
        return self::PREFIX.hash('sha256',get_current_blog_id().':'.$plan_hash);
    }

    private static function unique_index():bool {
        global $wpdb;
        $rows=$wpdb->get_results("SHOW INDEX FROM {$wpdb->options}",ARRAY_A);
        if(!is_array($rows)||$wpdb->last_error!==''){return false;}
        $indexes=[];
        foreach($rows as $row){
            if((int)$row['Non_unique']===0){$indexes[$row['Key_name']][]=$row;}
        }
        foreach($indexes as $index){
            if(count($index)===1&&$index[0]['Column_name']==='option_name'&&
                $index[0]['Sub_part']===null&&(int)$index[0]['Seq_in_index']===1){return true;}
        }
        return false;
    }

    /** The returned pending value is the compare-and-set token. */
    public static function reserve(string $key,string $plan_hash):array {
        global $wpdb;
        $previous=$wpdb->suppress_errors(true);
        try{
            if(!self::unique_index()){throw new RuntimeException('Draft ledger unique index unavailable.');}
            $record=['state'=>'pending','owner'=>get_current_user_id(),'plan_hash'=>$plan_hash,'attempt'=>wp_generate_uuid4(),'post_id'=>0,'reason'=>'reserved'];
            $encoded=self::encode($record);
            $affected=$wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",$key,$encoded));
            if($affected===false||$wpdb->last_error!==''){throw new RuntimeException('Draft reservation failed; do not retry automatically.');}
            $stored=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key));
            if($wpdb->last_error!==''||!is_string($stored)){throw new RuntimeException('Draft reservation cannot be verified.');}
            if($affected===1&&hash_equals($encoded,$stored)){return ['owned'=>true,'token'=>$encoded,'record'=>$record];}
            if($affected!==0){throw new RuntimeException('Draft reservation state is ambiguous.');}
            $prior=json_decode($stored,true);
            if(!is_array($prior)||($prior['plan_hash']??null)!==$plan_hash){throw new RuntimeException('Existing draft reservation is not interpretable.');}
            return ['owned'=>false,'record'=>$prior];
        }finally{$wpdb->suppress_errors($previous);}
    }

    public static function finish(string $key,array $reservation,string $state,int $post_id,string $reason):bool {
        global $wpdb;
        $record=$reservation['record'];
        $record['state']=$state;$record['post_id']=$post_id;$record['reason']=$reason;
        $encoded=self::encode($record);
        $previous=$wpdb->suppress_errors(true);
        try{
            $affected=$wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",
                $encoded,$key,$reservation['token']));
            if($affected!==1||$wpdb->last_error!==''){return false;}
            return $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key))===$encoded&&$wpdb->last_error==='';
        }finally{$wpdb->suppress_errors($previous);}
    }

    private static function encode(array $data):string {
        return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    }
}
