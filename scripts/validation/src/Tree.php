<?php

namespace Lavkoo\Validation;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Files of one repository, always in the same order. */
final class Tree
{
    public function __construct(public readonly string $root)
    {
    }

    /** @return list<string> paths below the root */
    public function files(string $folder, string $suffix): array
    {
        $path = $this->root . '/' . $folder;
        if (!is_dir($path)) {
            return [];
        }
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with($file->getFilename(), $suffix)) {
                $files[] = substr($file->getPathname(), strlen($this->root) + 1);
            }
        }
        sort($files);

        return $files;
    }

    public function read(string $file): string
    {
        return is_file($this->root . '/' . $file) ? (string) file_get_contents($this->root . '/' . $file) : '';
    }

    /** PHP without its comments, so a word in a docblock is not taken for a use of it. */
    public function code(string $file): string
    {
        $code = '';
        foreach (token_get_all($this->read($file)) as $token) {
            $code .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
        }

        return $code;
    }
}
