<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (!connectSQL()) {
  $url = "error/db";
  $urls = array('error', 'db');
}

function connectSQL() {
  global $dblink;
  $dblink = @mysqli_connect(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, DB_PORT);
  if (!$dblink) {
    flog(LEVEL_FATAL, 'Could not connect to SQL DB: '.mysqli_connect_errno().' '.mysqli_connect_error().' '.__FILE__.'/'.__LINE__);
    return false;
  }
  mysqli_set_charset($dblink, "utf8");
  // mysql_query('SET NAMES "utf8"', $dblink);
  return true;
}

/**
 * Get PDO database connection for modern components
 * 
 * @return PDO Database connection
 * @throws Exception If connection fails
 */
function getDbConnection(): PDO {
    static $pdo = null;
    
    if ($pdo === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            $pdo = new PDO($dsn, DB_USER, DB_PASSWORD, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            flog(LEVEL_FATAL, 'Could not connect to PDO DB: ' . $e->getMessage() . ' ' . __FILE__ . '/' . __LINE__);
            throw new Exception('Database connection failed');
        }
    }
    
    return $pdo;
}

function mysqli_prepared_query($link,$sql,$typeDef = FALSE, $params = FALSE) {
  $thisMethodStart=microtime(true);

  if($stmt = mysqli_prepare($link,$sql)){
    if (!is_array($params)) {
      $params=array();
    }
    if(count($params) == count($params,1)){
      $params = array($params);
      $multiQuery = FALSE;
    } else {
      $multiQuery = TRUE;
    }

    $bindParams = array();
    if($typeDef){
      $bindParams = array();
      $bindParamsReferences = array();
      $bindParams = array_pad($bindParams,(count($params,1)-count($params))/count($params),"");
      foreach($bindParams as $key => $value){
        $bindParamsReferences[$key] = &$bindParams[$key];
      }
      array_unshift($bindParamsReferences,$typeDef);
      $bindParamsMethod = new ReflectionMethod('mysqli_stmt', 'bind_param');
      $bindParamsMethod->invokeArgs($stmt,$bindParamsReferences);
    }

    $result = array();
    foreach($params as $queryKey => $query){
      foreach($bindParams as $paramKey => $value){
        $bindParams[$paramKey] = $query[$paramKey];
      }
      $queryResult = array();
      if(mysqli_stmt_execute($stmt)){
        $resultMetaData = mysqli_stmt_result_metadata($stmt);
        if($resultMetaData){
          $stmtRow = array();
          $rowReferences = array();
          while ($field = mysqli_fetch_field($resultMetaData)) {
            $rowReferences[] = &$stmtRow[$field->name];
          }
          mysqli_free_result($resultMetaData);
          $bindResultMethod = new ReflectionMethod('mysqli_stmt', 'bind_result');
          $bindResultMethod->invokeArgs($stmt, $rowReferences);
          while(mysqli_stmt_fetch($stmt)){
            $row = array();
            foreach($stmtRow as $key => $value){
              $row[$key] = $value;
            }
            $queryResult[] = $row;
          }
          mysqli_stmt_free_result($stmt);
        } else {
          $queryResult[] = mysqli_stmt_affected_rows($stmt);
        }
      } else {
        $queryResult[] = FALSE;
      }
      $result[$queryKey] = $queryResult;
    }
    mysqli_stmt_close($stmt);
  } else {
    if (DEBUG_DB) {
        // flog(LEVEL_DEBUG, (microtime(true)-STARTMILLIS).'ms  '.DEBUG_INSTANCE.'  '.(microtime(true)-$thisMethodStart).' SQL82 '.$sql.' '.json_encode($params).' '.__FILE__.'/'.__LINE__);
        $GLOBALS['dbQueryNo']++;
        flog(LEVEL_DEBUG, ';'.$GLOBALS['dbQueryNo'].';'.round(microtime(true)-STARTMILLIS,2).'ms;'.DEBUG_INSTANCE.';'.round(microtime(true)-$thisMethodStart, 2).';SQL84;'.$sql.';'.json_encode($params).';'.txtTrace());
    }
    throw new Exception('Could not prepare SQL query '.$sql);
    $result = FALSE;
  }

  if (DEBUG_DB) {
      $GLOBALS['dbQueryNo']++;
      flog(LEVEL_DEBUG, ';'.$GLOBALS['dbQueryNo'].';'.round(microtime(true)-STARTMILLIS,2).'ms;'.DEBUG_INSTANCE.';'.round(microtime(true)-$thisMethodStart, 2).';SQL92;'.$sql.';'.json_encode($params).';'.txtTrace());
  }

  if($multiQuery){
    return $result;
  } else {
    return $result[0];
  }
}

function sqlSelect1($query, $paramTypes=false, $params=false) {
  global $dblink;

  $r = mysqli_prepared_query($dblink, $query, $paramTypes, $params);
  if (count($r)>0) {
    return $r[0];
  }
  else {
    return false;
  }
}

function sqlSelect($query, $paramTypes=false, $params=false) {
  global $dblink;

  return mysqli_prepared_query($dblink, $query, $paramTypes, $params);
}


function sqlQueryIgnoreErrors($query, $types='', $params=array()) {
  sqlQuery($query, $types, $params, true);
}

function sqlQueryWithRetry($retries, $sleepDelay, $query, $types='', $params=array()) {
  for ($i=0; $i<$retries; $i++) {
    try {
      return sqlQuery($query, $types, $params);
    } catch (Exception $e) {
      // echo 'Retry#'.$i.' Caught exception: ',  $e->getMessage(), "\n";
      sleep($sleepDelay);
    }
  }
  return false;
}

function sqlQuery($query, $types='', $params=array(), $ignoreErrors=false) {
  global $dblink;
  // flog(LEVEL_DEBUG, 'SQL Query: '.$query.' '.var_export($params, true), 'SQL');
  $thisMethodStart=microtime(true);

  if ($stmt = mysqli_prepare($dblink, $query)) {
    // MODERN DYNAMIC PARAMETER BINDING - handles any number of parameters
    if (!empty($params)) {
      // Create array with types as first element, followed by parameter references
      $bindParams = array($types);
      foreach ($params as $key => $value) {
        $bindParams[] = &$params[$key]; // Pass by reference as required by mysqli_stmt_bind_param
      }
      
      // Use call_user_func_array to dynamically bind any number of parameters
      if (!@call_user_func_array('mysqli_stmt_bind_param', array_merge(array($stmt), $bindParams))) {
        flog(LEVEL_ERROR, 'Could not bind '.count($params).' SQL query params: '.$query.' '.$types.' '.var_export($params, true).' '.mysqli_connect_errno().' '.mysqli_connect_error().' '.__FILE__.'/'.__LINE__, 'SQL');
        if (!$ignoreErrors) throw new Exception('Could not bind params to query: '.$query);
      }
    }

    if (@mysqli_stmt_execute($stmt)) {
      if (DEBUG_DB) {
        // flog(LEVEL_DEBUG, (microtime(true)-STARTMILLIS).'ms  '.DEBUG_INSTANCE.'  '.(microtime(true)-$thisMethodStart).' SQL295 '.$query.' '.json_encode($params).' '.__FILE__.'/'.__LINE__);
        $GLOBALS['dbQueryNo']++;
        // flog(LEVEL_DEBUG, ';'.$GLOBALS['dbQueryNo'].';'.(microtime(true)-STARTMILLIS).'ms;'.DEBUG_INSTANCE.';'.(microtime(true)-$thisMethodStart).';SQL82;'.$query.';'.json_encode($params).';'.__FILE__.'/'.__LINE__.';'.txtTrace());
        flog(LEVEL_DEBUG, ';'.$GLOBALS['dbQueryNo'].';'.round(microtime(true)-STARTMILLIS,2).'ms;'.DEBUG_INSTANCE.';'.round(microtime(true)-$thisMethodStart, 2).';SQL302;'.$query.';'.json_encode($params).';'.txtTrace());
      }
      return mysqli_stmt_insert_id($stmt);
    }
    else {
      flog(LEVEL_ERROR, 'Could not execute SQL query: '.$query.' '.var_export($params, true).' '.mysqli_stmt_error($stmt).' '.__FILE__.'/'.__LINE__, 'SQL');
      if (!$ignoreErrors) {
        throw new Exception('Could not execute SQL query: '.$query);
      }
    }
  }
  else {
    flog(LEVEL_ERROR, 'Could not prepare SQL query: '.$query.' '.mysqli_connect_errno().' '.mysqli_connect_error().' '.__FILE__.'/'.__LINE__, 'SQL');
    if (!$ignoreErrors) throw new Exception('Could not prepare SQL query: '.$query);
  }
}


function bpmLogBulkInsert() {
  global $dblink;
  mysqli_autocommit($dblink, FALSE);

  $cachedLogs=$GLOBALS['bpm_logs2insert'];
  if (count($cachedLogs)==0) {
    return;
  }

  $query="INSERT INTO bpm_log (instance, txt, from_step, to_step, human, created_instance) VALUES (?, ?, ?, ?, ?, ?)";
  $types='isssii';
  $thisMethodStart=microtime(true);

  if ($stmt = mysqli_prepare($dblink, $query)) {
    foreach ($cachedLogs AS $params) {
      if (@mysqli_stmt_bind_param($stmt, $types, $params[0], $params[1], $params[2], $params[3], $params[4], $params[5])) {
          @mysqli_stmt_execute($stmt);
      }
      else {
        flog(LEVEL_ERROR, 'Could not bind SQL query params: '.$query.' '.var_export($params, true).' '.mysqli_connect_errno().' '.mysqli_connect_error().' '.__FILE__.'/'.__LINE__, 'SQL');
        throw new Exception('Could not bind params to query'.$query);
      }
    }

    $GLOBALS['dbQueryNo']++;
    // flog(LEVEL_DEBUG, ';'.$GLOBALS['dbQueryNo'].';'.(microtime(true)-STARTMILLIS).'ms;'.DEBUG_INSTANCE.';'.(microtime(true)-$thisMethodStart).';SQL339;'.$query.';'.count($cachedLogs).' records;'.__FILE__.'/'.__LINE__.';'.txtTrace());
    flog(LEVEL_DEBUG, ';'.$GLOBALS['dbQueryNo'].';'.round(microtime(true)-STARTMILLIS,2).'ms;'.DEBUG_INSTANCE.';'.round(microtime(true)-$thisMethodStart, 2).';SQL348;'.$query.';'.json_encode($params).';'.txtTrace());
    @mysqli_stmt_close($stmt);
    mysqli_commit($dblink);
    mysqli_autocommit($dblink, TRUE);
    /*
    if (@mysqli_stmt_execute($stmt)) {
      if (DEBUG_DB) {
          flog(LEVEL_DEBUG, ';'.(microtime(true)-STARTMILLIS).'ms;'.DEBUG_INSTANCE.';'.(microtime(true)-$thisMethodStart).';SQL339;'.$query.';'.count($cachedLogs).' records;'.__FILE__.'/'.__LINE__);
      }
      return;
    }
    else {
      flog(LEVEL_ERROR, 'Could not execute SQL query: '.$query.' '.var_export($params, true).' '.mysqli_stmt_error($stmt).' '.__FILE__.'/'.__LINE__, 'SQL');
      echo $query;
      var_dump($cachedLogs);
      echo 'DB Error: ';
      echo mysqli_error($dblink);
      throw new Exception('Could not execute SQL query: '.$query);
    }
    */
  }
  else {
    flog(LEVEL_ERROR, 'Could not prepare SQL query: '.$query.' '.mysqli_connect_errno().' '.mysqli_connect_error().' '.__FILE__.'/'.__LINE__, 'SQL');
    throw new Exception('Could not prepare SQL query: '.$query);
  }
}

function quote_ins() {

}
?>
