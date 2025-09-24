<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Models\Statement;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;


class StatementController extends Controller
{

    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Statements View Statements', ['only' => ['index']]);
        $this->middleware('permission:Statements View Statement By ID', ['only' => ['show']]);
        $this->middleware('permission:Statements Add Statement', ['only' => ['store']]);
        $this->middleware('permission:Statements Edit Statement', ['only' => ['update']]);
        $this->middleware('permission:Statements Delete Statement', ['only' => ['delete']]);
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $statements = Statement::paginate(50);
        return $this->apiResponse($statements, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|unique:units|max:255|unique:statements',

        ]);

        if ($validator->fails()) {

            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $request['created_by'] = auth()->user()->id;
        $statement = Statement::create($request->all());
        return $this->apiResponse($statement, MessageConstants::STORE_SUCCESS, 200);
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $statement = Statement::find($id);

        if (!$statement) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        return $this->apiResponse($statement, MessageConstants::SHOW_SUCCESS, 200);
    }


    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required', 'unique:statements', 'max:255',
                Rule::unique('statements')->ignore($id),
            ],

        ]);

        if ($validator->fails()) {

            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $statement = Statement::find($id);

        if (!$statement) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $statement->update($request->all());

        if ($statement) {
            return $this->apiResponse($statement, MessageConstants::UPDATE_SUCCESS, 200);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function delete($id)
    {
        $statement = Statement::find($id);

        if (!$statement) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $statement->delete();

        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }
}
