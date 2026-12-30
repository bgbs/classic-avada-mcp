<?php
declare(strict_types=1);

// Offline diagnostic only. No WP bootstrap, database or network connection.
// Pass a private JSON document on stdin; no source bytes in arguments/output.
require __DIR__.'/../src/Avada/LosslessDocument.php';
require __DIR__.'/../src/Avada/NativeSaveComparison.php';

use AvadaMcp\Avada\NativeSaveComparison;
try{
    if(PHP_SAPI!=='cli'){throw new RuntimeException('CLI required.');}
    $raw=stream_get_contents(STDIN,2097153);
    if(!is_string($raw)||strlen($raw)>2097152){throw new InvalidArgumentException('Input exceeds limit.');}
    $input=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($input)||array_diff(array_keys($input),['approved','saved','revision','before_meta','after_meta'])!==[]||
        !is_string($input['approved']??null)||!is_string($input['saved']??null)||
        (isset($input['revision'])&&!is_string($input['revision']))||
        (isset($input['before_meta'])&&!is_array($input['before_meta']))||
        (isset($input['after_meta'])&&!is_array($input['after_meta']))){
        throw new InvalidArgumentException('Invalid comparison input.');
    }
    $result=NativeSaveComparison::compare($input['approved'],$input['saved'],$input['revision']??null,
        $input['before_meta']??null,$input['after_meta']??null);
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;
}catch(Throwable $e){
    // Never echo source bytes or exception detail from untrusted input.
    fwrite(STDERR,"Native save comparison refused: invalid or unsupported input.\n");
    exit(1);
}
