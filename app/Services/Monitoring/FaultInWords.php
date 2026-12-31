<?php

namespace App\Services\Monitoring;

/** What broke, as a person says it. The class of the exception is the only thing read; one nobody here knows keeps its own name. */
final class FaultInWords
{
    public static function of(?string $exception): string
    {
        $name = class_basename(str_replace('.', '\\', (string) $exception));

        return match (true) {
            $name === '' => translate('something_broke'),
            in_array($name, ['QueryException', 'PDOException', 'UniqueConstraintViolationException', 'DeadlockException'], true) => translate('the_database_refused'),
            in_array($name, ['ModelNotFoundException', 'RecordsNotFoundException', 'NotFoundHttpException', 'RouteNotFoundException'], true) => translate('something_was_looked_for_and_not_found'),
            in_array($name, ['SocketException', 'HttpException', 'DioException', 'ConnectionException', 'ConnectException', 'RequestException', 'GuzzleException', 'TransportException', 'ServerException', 'ClientException'], true) => translate('an_outside_service_did_not_answer'),
            in_array($name, ['ViewException', 'CompilationException'], true) => translate('a_page_could_not_be_drawn'),
            in_array($name, ['MaxAttemptsExceededException', 'TimeoutExceededException', 'ManuallyFailedException'], true) => translate('work_in_the_line_was_given_up'),
            in_array($name, ['ValidationException', 'InvalidArgumentException', 'DomainException', 'UnexpectedValueException'], true) => translate('something_was_not_as_expected'),
            in_array($name, ['AuthenticationException', 'AuthorizationException', 'AccessDeniedHttpException', 'TokenMismatchException'], true) => translate('somebody_was_not_let_in'),
            in_array($name, ['TypeError', 'Error', 'ErrorException', 'ParseError', 'BadMethodCallException', 'ArgumentCountError', 'LogicException', 'RuntimeException', 'BindingResolutionException', 'DivisionByZeroError', 'ValueError', '_TypeError', 'StateError', 'RangeError', 'NoSuchMethodError', 'LateError', 'ConcurrentModificationError', 'UnsupportedError'], true) => translate('the_code_stumbled'),
            $name === 'FatalError', $name === 'OutOfMemoryError' => translate('the_server_ran_out_of_breath'),
            default => $name,
        };
    }
}
