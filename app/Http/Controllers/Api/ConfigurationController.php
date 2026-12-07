<?php

namespace App\Http\Controllers\Api;

use DB;
use App\User;
use Exception;
use App\Services\StorageService;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PlanRequest;
use App\Http\Requests\Api\ConfigurationRequest;
use App\Http\Requests\Api\ConfigurationSoftwareRequest;
use App\Http\Requests\Api\ConfigurationSoftwarePayrollRequest;
use App\Http\Requests\Api\ConfigurationResolutionRequest;
use App\Http\Requests\Api\ConfigurationCertificateRequest;
use App\Http\Requests\Api\ConfigurationEnvironmentRequest;
use App\Http\Requests\Api\AdministratorRequest;
use App\Http\Requests\Api\ConfigurationLogoRequest;
use App\Http\Requests\Api\ConfigurationInitialDocumentRequest;
use App\Http\Requests\Api\CustomerRequest;
use Carbon\Carbon;
use App\HealthTypeDocumentIdentification;
use App\HealthTypeUser;
use App\HealthCoverage;
use App\HealthContractingPaymentMethod;
use App\Resolution;
use App\Certificate;
use App\Administrator;
use App\TypePlan;
use App\Company;
use App\Customer;
use App\Software;
use App\Document;
use App\ReceivedDocument;
use App\Log;
use App\Traits\DocumentTrait;

/**
 * @OA\Info(title="Configuracion de empresa", version="ubl2.1")
 *
 * @OA\SecurityScheme(
 *     securityScheme="Bearer",
 *     type="http",
 *     scheme="bearer",
 *     bearerFormat="JWT",
 *     description="Token de acceso que se debe incluir en el encabezado Authorization."
 * )
 */

class ConfigurationController extends Controller
{
    use DocumentTrait;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware(['api.token'])
            ->only('store');
    }

    private function getResolutionEnvironmentId(Company $company, $type_document_id = null)
    {
        $type_document_id = $type_document_id !== null ? (int) $type_document_id : null;

        if ($type_document_id === null) {
            return $company->type_environment_id ?? 2;
        }

        if (in_array($type_document_id, [8, 14], true)) {
            return $company->event_type_environment_id ?? $company->type_environment_id ?? 2;
        }

        if (in_array($type_document_id, [9, 10], true)) {
            return $company->payroll_type_environment_id ?? $company->type_environment_id ?? 2;
        }

        if (in_array($type_document_id, [11, 13], true)) {
            return $company->support_document_type_environment_id ?? $company->type_environment_id ?? 2;
        }

        if ($type_document_id >= 15 && $type_document_id <= 26) {
            return $company->eqdocs_type_environment_id ?? $company->type_environment_id ?? 2;
        }

        return $company->type_environment_id ?? 2;
    }

    public function table_health_type_document_identifications(){
        $health_type_document_identifications = HealthTypeDocumentIdentification::all();
        return compact('health_type_document_identifications');
    }

    public function table_health_type_users(){
        $health_type_users = HealthTypeUser::all();
        return compact('health_type_users');
    }

    public function table_health_contracting_payment_methods(){
        $health_contracting_payment_methods = HealthContractingPaymentMethod::all();
        return compact('health_contracting_payment_methods');
    }

    public function table_health_coverages(){
        $health_coverages = HealthCoverage::where('code', '!=', '01')->get();
        return compact('health_coverages');
    }

    public function table_health_invoice_without_contracts(){
        $health_invoice_without_contracts = \App\HealthInvoiceWithoutContract::all();
        return compact('health_invoice_without_contracts');
    }

    public function table_resolutions(Request $request, $identification_number = null, $type_document_id = null){
        $company = auth()->user()->company;

        // Prioridad 1: Parámetros de URL (compatibilidad hacia atrás)
        if ($identification_number === null) {
            $identification_number = $request->query('identification_number');
        }
        if ($type_document_id === null) {
            $type_document_id = $request->query('type_document_id');
        }

        try{
            // Si se proporciona identification_number, buscar esa empresa específica
            // Si no, usar la empresa del usuario autenticado
            if ($identification_number) {
                $targetCompany = Company::where('identification_number', $identification_number)->firstOrFail();
            } else {
                $targetCompany = $company;
            }

            $resolutions = Resolution::where('company_id', $targetCompany->id)
                ->filterByDocumentType($type_document_id);

            if ($type_document_id !== null) {
                $resolutions->where('type_environment_id', $this->getResolutionEnvironmentId($targetCompany, $type_document_id));
            }

            $resolutions = $resolutions->get();

            return compact('resolutions');
        } catch (Exception $e) {
            $resolutions = [];
            return compact('resolutions');
        }
    }


    public function emailconfig(Request $request)
    {
        // Autenticación por token
        $token = $request->bearerToken();
        $user = \App\User::where('api_token', $token)->first();

        if ($user) {
            if (
                !empty($user->mail_host) &&
                !empty($user->mail_port) &&
                !empty($user->mail_username) &&
                !empty($user->mail_password) &&
                !empty($user->mail_encryption)
            ) {
                return [
                    'message' => 'Configuración de envíos de e-mail personalizada para la empresa.',
                    'success' => true,
                    'MAIL_DRIVER' => config('mail.driver'),
                    'MAIL_HOST' => $user->mail_host,
                    'MAIL_PORT' => $user->mail_port,
                    'MAIL_USERNAME' => $user->mail_username,
                    'MAIL_PASSWORD' => '********',
                    'MAIL_ENCRYPTION' => $user->mail_encryption,
                    'MAIL_FROM_ADDRESS' => !empty($user->mail_from_address) ? $user->mail_from_address : config('mail.from.address'),
                    'MAIL_FROM_NAME' => !empty($user->mail_from_name) ? $user->mail_from_name : config('mail.from.name'),
                ];
            }
        }

        return [
            'message' => 'No tiene configuración personalizada para esta empresa. Se está usando la configuración general.',
            'success' => true,
            'MAIL_DRIVER' => config('mail.driver'),
            'MAIL_HOST' => config('mail.host'),
            'MAIL_PORT' => config('mail.port'),
            'MAIL_USERNAME' => config('mail.username'),
            'MAIL_PASSWORD' => '********',
            'MAIL_ENCRYPTION' => config('mail.encryption'),
            'MAIL_FROM_ADDRESS' => config('mail.from.address'),
            'MAIL_FROM_NAME' => config('mail.from.name'),
        ];
    }

    /**
     * Store Company.
     *
     * @param \App\Http\Requests\Api\ConfigurationRequest $request
     * @param int                                         $nit
     * @param int                                         $dv
     *
     * @return \Illuminate\Http\Response
     *
     * @OA\PathItem(
     *      path="/config/{nit}/{dv}",
     *      summary="Crear empresa",
     *      @OA\Parameter(
     *          name="nit",
     *          in="path",
     *          required=true,
     *          @OA\Schema(type="integer"),
     *          description="NIT de la Empresa"
     *      ),
     *      @OA\Parameter(
     *          name="dv",
     *          in="path",
     *          required=false,
     *          @OA\Schema(type="integer"),
     *          description="Digito de verificacion de la empresa"
     *      )
     * )
     */
    public function store(ConfigurationRequest $request, $nit, $dv = null)
    {
//        if($this->validarDigVerifDIAN($nit) != $dv)
//            return [
//                'message' => 'Error, el digito de verificacion no es valido para este NIT.',
//                'success' => false,
//            ];

        DB::beginTransaction();

        try {
//            $password = Str::random(80);
            $password = $nit;

            if(count(Company::where('identification_number', '=', $nit)->get()) > 0)
            {
                $operacion = "UPDATE";
                $user = User::where('id', '=', Company::where('identification_number', '=', $nit)->get()->first()->user_id)->get()->first();
            }
            else
                $operacion = "CREATE";

            $tax_id = $request->tax_id;
            if (!$tax_id) {
                $tax_id = ($request->type_regime_id == 2) ? 15 : 1;
            }
            if($operacion == "CREATE"){
                if (User::where('email', '=', $request->email)->exists()) {
                    DB::rollBack();

                    return response()->json([
                        'message' => 'Error de registro: el correo electrónico '.$request->email.' ya se encuentra registrado en otra empresa. Usa un correo electrónico diferente.',
                        'success' => false,
                    ], 422);
                }

                $user = User::create([
                    'name' => $request->business_name,
                    'email' => $request->email,
                    'password' => bcrypt($password),
                    'id_administrador' => $request->id_administrator ?? 1,
                    'mail_host' => $request->mail_host,
                    'mail_port' => $request->mail_port,
                    'mail_username' => $request->mail_username,
                    'mail_password' => $request->mail_password,
                    'mail_encryption' => $request->mail_encryption,
                    'mail_from_address' => $request->mail_from_address,
                    'mail_from_name' => $request->mail_from_name,
                ]);

                if($user->id_administrator == null && isset($request->id_administrator) && $request->id_administrator != null)
                  $user->id_administrator = $request->id_administrator;

                $user->api_token = hash('sha256', $password);

                if(isset($request->type_plan_id))
                    $start_plan_date = Carbon::now()->format('Y-m-d H:i');
                else
                    $start_plan_date = NULL;

                if(isset($request->type_plan2_id))
                    $start_plan_date2 = Carbon::now()->format('Y-m-d H:i');
                else
                    $start_plan_date2 = NULL;

                if(isset($request->type_plan3_id))
                    $start_plan_date3 = Carbon::now()->format('Y-m-d H:i');
                else
                    $start_plan_date3 = NULL;

                if(isset($request->type_plan4_id))
                    $start_plan_date4 = Carbon::now()->format('Y-m-d H:i');
                else
                    $start_plan_date4 = NULL;

                if(isset($request->absolut_plan_documents))
                    $absolut_start_plan_date = Carbon::now()->format('Y-m-d H:i');
                else
                    $absolut_start_plan_date = NULL;

                $user->company()->create([
                    'user_id' => $user->id,
                    'identification_number' => $nit,
                    'dv' => $dv,
                    'language_id' => $request->language_id ?? 79,
                    'tax_id' => $tax_id,
                    'type_environment_id' => $request->type_environment_id ?? 2,
                    'payroll_type_environment_id' => $request->payroll_type_environment_id ?? 2,
                    'eqdocs_type_environment_id' => $request->eqdocs_type_environment_id ?? 2,
                    // Se quedaban en NULL: el badge caía a Habilitación por el ?? 2 y el
                    // render del XML 05/95/88 reventaba al leer ->code sobre la relación nula.
                    'support_document_type_environment_id' => $request->support_document_type_environment_id ?? 2,
                    'event_type_environment_id' => $request->event_type_environment_id ?? 2,
                    'type_operation_id' => $request->type_operation_id ?? 10,
                    'type_document_identification_id' => $request->type_document_identification_id,
                    'country_id' => $request->country_id ?? 46,
                    'type_currency_id' => $request->type_currency_id ?? 35,
                    'type_organization_id' => $request->type_organization_id,
                    'type_regime_id' => $request->type_regime_id,
                    'type_liability_id' => $request->type_liability_id,
                    'type_liability_ids' => $request->type_liability_ids,
                    'municipality_id' => $request->municipality_id,
                    'merchant_registration' => $request->merchant_registration,
                    'address' => $request->address,
                    'phone' => $request->phone,
                    'type_plan_id' => $request->type_plan_id ?? 0,
                    'type_plan2_id' => $request->type_plan2_id ?? 0,
                    'type_plan3_id' => $request->type_plan3_id ?? 0,
                    'type_plan4_id' => $request->type_plan4_id ?? 0,
                    'absolut_plan_documents' => $request->absolut_plan_documents,
                    'state' => $request->state ?? 1,
                    'start_plan_date' => $start_plan_date,
                    'start_plan_date2' => $start_plan_date2,
                    'start_plan_date3' => $start_plan_date3,
                    'start_plan_date4' => $start_plan_date4,
                    'absolut_start_plan_date' => $absolut_start_plan_date,
                ]);

                $user->save();
            }
            else{
                if(count(User::where('email', '=', $request->email)->where('id', '!=', Company::where('identification_number', '=', $nit)->get()->first()->user_id)->get()) > 0){
                    DB::rollBack();

                    return [
                        'message' => 'Error de registro, el correo electronico ya existe o es el mismo que tiene registrado actualmente.',
                        'success' => false,
                    ];
                }

                if (!$request->tax_id) {
                    $tax_id = ($request->type_regime_id == 2) ? 15 : ($user->company->tax_id ?? 1);
                }

                if(isset($request->type_plan_id) && (($request->type_plan_id != $user->company->type_plan_id) || (isset($request->renew_plan) && $request->renew_plan == TRUE)))
                    $start_plan_date = Carbon::now()->format('Y-m-d H:i');
                else
                    if($request->start_plan_date)
                        $start_plan_date = $request->start_plan_date;
                    else
                        $start_plan_date = $user->company->start_plan_date;

                if(isset($request->type_plan2_id) && (($request->type_plan2_id != $user->company->type_plan2_id) || (isset($request->renew_plan2) && $request->renew_plan2 == TRUE)))
                    $start_plan_date2 = Carbon::now()->format('Y-m-d H:i');
                else
                    if($request->start_plan_date2)
                        $start_plan_date2 = $request->start_plan_date2;
                    else
                        $start_plan_date2 = $user->company->start_plan_date2;

                if(isset($request->type_plan3_id) && (($request->type_plan3_id != $user->company->type_plan3_id) || (isset($request->renew_plan3) && $request->renew_plan3 == TRUE)))
                    $start_plan_date3 = Carbon::now()->format('Y-m-d H:i');
                else
                    if($request->start_plan_date3)
                        $start_plan_date3 = $request->start_plan_date3;
                    else
                        $start_plan_date3 = $user->company->start_plan_date3;

                if(isset($request->type_plan4_id) && (($request->type_plan4_id != $user->company->type_plan4_id) || (isset($request->renew_plan4) && $request->renew_plan4 == TRUE)))
                    $start_plan_date4 = Carbon::now()->format('Y-m-d H:i');
                else
                    if($request->start_plan_date4)
                        $start_plan_date4 = $request->start_plan_date4;
                    else
                        $start_plan_date4 = $user->company->start_plan_date4;

                if(isset($request->absolut_plan_documents) && (($request->absolut_plan_documents != $user->company->absolut_plan_documents) || (isset($request->renew_absolut_plan) && $request->renew_absolut_plan == TRUE)))
                    $absolut_start_plan_date = Carbon::now()->format('Y-m-d H:i');
                else
                    if($request->absolut_start_plan_date)
                        $absolut_start_plan_date = $request->absolut_start_plan_date;
                    else
                        $absolut_start_plan_date = $user->company->absolut_start_plan_date;

                $user->update([
                    'name' => $request->business_name,
                    'email' => $request->email,
                    'id_administrator' => $request->id_administrator ?? $user->id_administrator,
                    'mail_host' => $request->mail_host,
                    'mail_port' => $request->mail_port,
                    'mail_username' => $request->mail_username,
                    'mail_password' => $request->mail_password,
                    'mail_encryption' => $request->mail_encryption,
                    'mail_from_address' => $request->mail_from_address,
                    'mail_from_name' => $request->mail_from_name,
                ]);
                $user->company()->update([
                    'dv' => $dv,
                    'language_id' => $request->language_id ?? 79,
                    'tax_id' => $tax_id,
//                    'type_environment_id' => $request->type_environment_id ?? 2,
//                    'payroll_type_environment_id' => $request->payroll_type_environment_id ?? 2,
                    'type_operation_id' => $request->type_operation_id ?? 10,
                    'type_document_identification_id' => $request->type_document_identification_id,
                    'country_id' => $request->country_id ?? 46,
                    'type_currency_id' => $request->type_currency_id ?? 35,
                    'type_organization_id' => $request->type_organization_id,
                    'type_regime_id' => $request->type_regime_id,
                    'type_liability_id' => $request->type_liability_id,
                    'type_liability_ids' => $request->type_liability_ids,
                    'municipality_id' => $request->municipality_id,
                    'merchant_registration' => $request->merchant_registration,
                    'address' => $request->address,
                    'phone' => $request->phone,
                    'type_plan_id' => $request->type_plan_id ?? $user->company->type_plan_id,
                    'type_plan2_id' => $request->type_plan2_id ?? $user->company->type_plan2_id,
                    'type_plan3_id' => $request->type_plan3_id ?? $user->company->type_plan3_id,
                    'type_plan4_id' => $request->type_plan4_id ?? $user->company->type_plan4_id,
                    'absolut_plan_documents' => $request->absolut_plan_documents,
                    'state' => $request->state ?? $user->company->state,
                    'start_plan_date' => $start_plan_date,
                    'start_plan_date2' => $start_plan_date2,
                    'start_plan_date3' => $start_plan_date3,
                    'start_plan_date4' => $start_plan_date4,
                    'absolut_start_plan_date' => $absolut_start_plan_date,
                ]);
                $user->save();
            }

            // Crear customer por defecto si es una nueva company
            if($operacion == "CREATE") {
                $customer_document_number = '2222222222';
                $user->company->customers()->create([
                    'identification_number' => $customer_document_number,
                    'name' => 'Cliente por Defecto',
                    'email' => $user->email,
                    'password' => bcrypt($customer_document_number),
                    'companies_id' => $user->company->id,
                ]);
            }

            DB::commit();

            return [
                'success' => true,
                'message' => 'Empresa creada/actualizada con éxito',
                'password' => $user->password,
                'token' => $user->api_token,
                'company' => $user->company,
            ];
        } catch (Exception $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('ConfigurationController@store: '.$e->getMessage(), [
                'nit' => $nit,
                'email' => $request->email,
            ]);

            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store software.
     *
     * @param \App\Http\Requests\Api\ConfigurationSoftwareRequest $request
     *
     * @return \Illuminate\Http\Response
     *
     *
     * @OA\PathItem(path="/config/software",summary="Crear o actualizar software")
     */
    public function storeSoftware(ConfigurationSoftwareRequest $request)
    {
        DB::beginTransaction();

        try {
//            auth()->user()->company->software()->delete();
            $s = auth()->user()->company->software;
            if(is_null(auth()->user()->company->software))
                $software = auth()->user()->company->software()->create(
                    [
                        'identifier' => isset($request->id) ? $request->id : '',
                        'pin' => isset($request->pin) ? $request->pin : '',
                        'url' => isset($request->url) ? $request->url : 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
                        'url_payroll' => isset($request->urlpayroll) ? $request->urlpayroll : 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
                        'identifier_payroll' => isset($request->idpayroll) ? $request->idpayroll : '',
                        'pin_payroll' => isset($request->pinpayroll) ? $request->pinpayroll : '',
//                        'url_sd' => $request->urlsd ?? 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
//                        'identifier_sd' => $request->idsd ?? '',
//                        'pin_sd' => $request->pinsd ?? '',
                        'url_eqdocs' => isset($request->urleqdocs) ? $request->urleqdocs : 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
                        'identifier_eqdocs' => isset($request->ideqdocs) ? $request->ideqdocs : '',
                        'pin_eqdocs' => isset($request->pineqdocs) ? $request->pineqdocs : '',
                        'url_support_document' => isset($request->urlsupportdocument) ? $request->urlsupportdocument : 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
                        'identifier_support_document' => isset($request->idsupportdocument) ? $request->idsupportdocument : (isset($request->identifier_support_document) ? $request->identifier_support_document : ''),
                        'pin_support_document' => isset($request->pinsupportdocument) ? $request->pinsupportdocument : (isset($request->pin_support_document) ? $request->pin_support_document : ''),
                        'url_event' => isset($request->urlevent) ? $request->urlevent : 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
                    ]
                );
            else
                $software = auth()->user()->company->software()->update(
                    [
                        'identifier' => isset($request->id) ? $request->id : $s->identifier,
                        'pin' => isset($request->pin) ? $request->pin : $s->pin,
                        'url' => isset($request->url) ? $request->url : $s->url,
                        'url_payroll' => isset($request->urlpayroll) ? $request->urlpayroll : $s->url_payroll,
                        'identifier_payroll' => isset($request->idpayroll) ? $request->idpayroll : $s->identifier_payroll,
                        'pin_payroll' => isset($request->pinpayroll) ? $request->pinpayroll : $s->pin_payroll,
//                        'url_sd' => $request->urlsd ?? 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
//                        'identifier_sd' => $request->idsd ?? $s->identifier_sd,
//                        'pin_sd' => $request->pinsd ?? $s->pin_sd,
                        'url_eqdocs' => isset($request->urleqdocs) ? $request->urleqdocs : $s->url_eqdocs,
                        'identifier_eqdocs' => isset($request->ideqdocs) ? $request->ideqdocs : $s->identifier_eqdocs,
                        'pin_eqdocs' => isset($request->pineqdocs) ? $request->pineqdocs :  $s->pin_eqdocs,
                        'url_support_document' => isset($request->urlsupportdocument) ? $request->urlsupportdocument : $s->url_support_document,
                        'identifier_support_document' => isset($request->idsupportdocument) ? $request->idsupportdocument : (isset($request->identifier_support_document) ? $request->identifier_support_document : $s->identifier_support_document),
                        'pin_support_document' => isset($request->pinsupportdocument) ? $request->pinsupportdocument : (isset($request->pin_support_document) ? $request->pin_support_document : $s->pin_support_document),
                        'url_event' => isset($request->urlevent) ? $request->urlevent : $s->url_event,
                    ]
                );

            DB::commit();

            $s = Software::where('company_id', auth()->user()->company->id)->firstOrFail();
            return [
                'success' => true,
                'message' => 'Software creado/actualizado con éxito',
                'software' => $s,
            ];
        } catch (Exception $e) {
            DB::rollBack();

            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Certificate End Date.
     *
     *
     * @return \Illuminate\Http\Response
     */
    public function CertificateEndDate($user = FALSE)
    {
        if($user === FALSE)
            $company = auth()->user()->company;
        else
            $company = $user->company;
        // Certificados SIEMPRE se leen localmente (necesarios para OpenSSL)
        $pfxContent = StorageService::getLocal("certificates/".$company->certificate->name);
        try {
            if (!openssl_pkcs12_read($pfxContent, $x509certdata, $company->certificate->password)) {
                throw new Exception('The certificate could not be read.');
            }
            else{
                $CertPriv   = array();
                $CertPriv   = openssl_x509_parse(openssl_x509_read($x509certdata['cert']));

                $PrivateKey = $x509certdata['pkey'];

                $pub_key = openssl_pkey_get_public($x509certdata['cert']);
                $keyData = openssl_pkey_get_details($pub_key);

                $PublicKey  = $keyData['key'];

//                return $CertPriv['name'];                           //Nome
//                return $CertPriv['hash'];                           //hash
//                return $CertPriv['subject']['C'];                   //País
//                return $CertPriv['subject']['ST'];                  //Estado
//                return $CertPriv['subject']['L'];                   //Município
//                return $CertPriv['subject']['CN'];                  //Razão Social e CNPJ / CPF
                return date('d/m/Y', $CertPriv['validTo_time_t'] ); //Validade
//                return $CertPriv['extensions']['subjectAltName'];   //Emails Cadastrados separado por ,
//                return $CertPriv['extensions']['authorityKeyIdentifier'];
//                return $CertPriv['issuer'];                   //Emissor
//                return $PublicKey;
//                return $PrivateKey;
            }
        } catch (Exception $e) {
            if (false == ($error = openssl_error_string())) {
                return response([
                    'message' => $e->getMessage(),
                    'errors' => [
                        'certificate' => 'The base64 encoding is not valid.',
                    ],
                ], 422);
            }
            return $pfxContent;
        }
    }

    public function certificates_listing($company_identification_number = FALSE){
        $user = auth()->user();
        $company = $user->company;

        $administrator = Administrator::where('identification_number', $company->identification_number)->get();
        if(count($administrator) > 0){
            if($company_identification_number)
                $certificates = Certificate::where('name', '=', $company_identification_number.$this->validarDigVerifDIAN($company_identification_number).'.p12')->get();
            else
                $certificates = Certificate::where('id', '>', 0)->get();

            return[
                'success' => true,
                'certificates' => $certificates,
            ];
        }
        else
            return[
                'success' => false,
                'message' => 'No se pudo ejecutar la peticion, no pertenece al grupo de ADMINISTRADORES...',
            ];
    }

    /**
     * Store certificate.
     *
     * @param \App\Http\Requests\Api\ConfigurationCertificateRequest $request
     *
     * @return \Illuminate\Http\Response
     */
    public function storeCertificate(ConfigurationCertificateRequest $request)
    {
        try {
            if (!base64_decode($request->certificate, true)) {
                throw new Exception('The given data was invalid.');
            }
            $certificateBinary = base64_decode($request->certificate);
            // Con OpenSSL 3 un .p12 legacy (RC2/3DES) puede leerse "parcialmente":
            // devuelve true con la llave pero sin la clave 'cert', por eso se valida tambien
            if (!openssl_pkcs12_read($certificateBinary, $certificate, $request->password) || empty($certificate['cert'])) {
                // Intentar modernizar el certificado legacy
                try {
                    $modernizer = new \App\Services\CertificateModernizerService();
                    $modernBase64 = $modernizer->convertLegacyToModern($request->certificate, $request->password);
                    if (!$modernBase64) {
                        throw new Exception('No se obtuvo certificado modernizado.');
                    }
                    $certificateBinary = base64_decode($modernBase64);
                } catch (Exception $exModern) {
                    return response([
                        'message' => $exModern->getMessage(),
                        'errors' => [
                            'certificate' => 'No se pudo convertir el certificado legacy.',
                        ],
                    ], 422);
                }
            }
        } catch (Exception $e) {
            if (false == ($error = openssl_error_string())) {
                return response([
                    'message' => $e->getMessage(),
                    'errors' => [
                        'certificate' => 'The base64 encoding is not valid.',
                    ],
                ], 422);
            }

            return response([
                'message' => $e->getMessage(),
                'errors' => [
                    'certificate' => $error,
                    'password' => $error,
                ],
            ], 422);
        }

        DB::beginTransaction();

        try {
            auth()->user()->company->certificate()->delete();

            $company = auth()->user()->company;
            $name = "{$company->identification_number}{$company->dv}.p12";

            // Certificados SIEMPRE se guardan localmente (necesarios para OpenSSL)
            StorageService::putLocal("certificates/{$name}", $certificateBinary);

            $pfxContent = StorageService::getLocal("certificates/{$name}");
            if (!openssl_pkcs12_read($pfxContent, $x509certdata, $request->password) || empty($x509certdata['cert'])) {
                throw new Exception('The certificate could not be read.');
            }
            else{
                $CertPriv   = array();
                $CertPriv   = openssl_x509_parse(openssl_x509_read($x509certdata['cert']));
                $PrivateKey = $x509certdata['pkey'];
                $pub_key = openssl_pkey_get_public($x509certdata['cert']);
                $keyData = openssl_pkey_get_details($pub_key);
                $PublicKey  = $keyData['key'];
                $expiration_date = date('Y/m/d H:i:s', $CertPriv['validTo_time_t']);
            }

            $certificate = auth()->user()->company->certificate()->create([
                'name' => $name,
                'password' => $request->password,
                'expiration_date' => $expiration_date,
            ]);

            DB::commit();

            return [
                'success' => true,
                'message' => 'Certificado creado con éxito',
                'certificado' => $certificate,
            ];
        } catch (Exception $e) {
            DB::rollBack();

            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Download certificate.
     * Devuelve el .p12 de la empresa autenticada codificado en base64.
     *
     * @return \Illuminate\Http\Response
     */
    public function downloadCertificate()
    {
        $company = auth()->user()->company;
        $certificate = $company->certificate;

        if (!$certificate) {
            return response([
                'success' => false,
                'message' => 'La empresa no tiene un certificado registrado.',
            ], 404);
        }

        $path = "certificates/{$certificate->name}";

        if (!StorageService::existsLocalStorage($path)) {
            return response([
                'success' => false,
                'message' => 'El archivo del certificado no se encuentra en el servidor.',
            ], 404);
        }

        return [
            'success' => true,
            'name' => $certificate->name,
            'expiration_date' => $certificate->expiration_date,
            'certificate' => base64_encode(StorageService::getLocal($path)),
        ];
    }

    /**
     * Store logo.
     *
     * @param \App\Http\Requests\Api\ConfigurationLogoRequest $request
     *
     * @return \Illuminate\Http\Response
     */
    public function storeLogo(ConfigurationLogoRequest $request)
    {
        try {
            $company = auth()->user()->company;
            $this->persistCompanyLogo($company, $request->logo, false);

            return [
                'success' => true,
                'message' => 'Logo almacenado con éxito',
            ];
        } catch (Exception $e) {
            $invalid = in_array($e->getMessage(), [
                'The base64 encoding is not valid.',
                'The logo is not a valid image.',
                'The logo must be a JPG or PNG image.',
            ], true);

            if ($invalid) {
                return response([
                    'message' => 'The given data was invalid.',
                    'errors' => [
                        'logo' => $e->getMessage(),
                    ],
                ], 422);
            }

            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store resolution.
     *
     * @param \App\Http\Requests\Api\ConfigurationResolutionRequest $request
     *
     * @return \Illuminate\Http\Response
     */
    public function storeResolution(ConfigurationResolutionRequest $request)
    {
        DB::beginTransaction();

        try {
            $company = auth()->user()->company;
            $environment_id = $this->getResolutionEnvironmentId($company, $request->type_document_id);

            if($request->delete_all_type_resolutions){
                $resolution = $company->resolutions()
                    ->where('type_document_id', $request->type_document_id)
                    ->where('type_environment_id', $environment_id)
                    ->get();
                if(count($resolution) > 0)
                    foreach($resolution as $r)
                        $r->delete();
            }
            $resolution = $company->resolutions()->updateOrCreate([
                'type_document_id' => $request->type_document_id,
                'resolution' => $request->resolution,
                'prefix' => $request->prefix,
                'type_environment_id' => $environment_id,
            ], [
                'resolution_date' => $request->resolution_date,
                'technical_key' => $request->technical_key,
                'from' => $request->from,
                'to' => $request->to,
                'date_from' => $request->date_from,
                'date_to' => $request->date_to,
            ]);

            DB::commit();

            return [
                'success' => true,
                'message' => 'Resolución creada/actualizada con éxito',
                'resolution' => $resolution,
            ];
        } catch (Exception $e) {
            DB::rollBack();

            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Register Customer.
     *
     * @param \App\Http\Requests\Api\CustomerRequest $request
     *
     * @return \Illuminate\Http\Response
     */
    public function RegCustomer(CustomerRequest $request)
    {
        try{
            $r = $this->registerCustomer($request, $request->sendnotification, true);
            return [
                'success' => true,
                'message' => 'Cliente creado/actualizado con exito.',
            ];
        }
        catch (Exception $e) {
            return [
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ];
        }
    }

    /**
     * Store Initial Document.
     *
     * @param \App\Http\Requests\Api\ConfigurationInitialDocumentRequest $request
     *
     * @return \Illuminate\Http\Response
     */
    public function storeInitialDocument(ConfigurationInitialDocumentRequest $request)
    {
        DB::beginTransaction();

        try {
            $initialdocument = Document::updateOrCreate([
                'identification_number' => $request->identification_number,
                'type_document_id' => $request->type_document_id,
                'prefix' => $request->prefix,
                'cufe' => 'cufe-initial-number',
            ],
            [
                'number' => $request->number,
                'state_document_id' => 1,
                'customer' => '222222222222',
                'xml' => 'INITIAL_NUMBER.XML',
                'client_id' => '222222222222',
                'client' => json_encode([]),
                'currency_id' => 35,
                'sale' => 0,
                'total_discount' => 0,
                'taxes' => json_encode([]),
                'total_tax' => 0,
                'subtotal' => 0,
                'total' => 0,
                'version_ubl_id' => 2,
                'ambient_id' => 2,
                'request_api' => json_encode([]),
                'pdf' => 'INITIAL_NUMBER.PDF',
                'date_issue' => date("Y-m-d H:i:s"),
            ]);

            $initialdocument->save();

            DB::commit();

            return [
                'success' => true,
                'message' => 'Documento Inicial creado/actualizado con éxito',
                'number' => $request->number,
            ];
        } catch (Exception $e) {
            DB::rollBack();

            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store environment.
     *
     * @param \App\Http\Requests\Api\ConfigurationEnvironmentRequest $request
     *
     * @return \Illuminate\Http\Response
     */
    public function storeEnvironment(ConfigurationEnvironmentRequest $request)
    {
        DB::beginTransaction();
        
        try {
            $company = auth()->user()->company;
            
            // Verificar si existe software configurado
            if (!$company->software) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se ha configurado el software para esta empresa. Configure el software primero.'
                ], 400);
            }

            // Preparar datos de ambiente con mapeo correcto
            $environmentData = [];
            
            // filled() y no has(): un payload que manda el campo en null (modulo no
            // configurado del lado del cliente) dejaba la columna en NULL mientras la URL
            // del software se quedaba como estaba, que es la misma desincronizacion.

            // Factura de ventas (Invoice)
            if ($request->filled('type_environment_id') || $request->filled('factura_ventas')) {
                $environmentData['type_environment_id'] = $request->type_environment_id ?? $request->factura_ventas;
            }

            // Nómina (Payroll)
            if ($request->filled('payroll_type_environment_id') || $request->filled('nomina')) {
                $environmentData['payroll_type_environment_id'] = $request->payroll_type_environment_id ?? $request->nomina;
            }

            // POS (Equivalent Documents)
            if ($request->filled('eqdocs_type_environment_id') || $request->filled('pos')) {
                $environmentData['eqdocs_type_environment_id'] = $request->eqdocs_type_environment_id ?? $request->pos;
            }

            // Documentos Soporte (Support Documents)
            if ($request->filled('support_document_type_environment_id') || $request->filled('documentos_soporte')) {
                $environmentData['support_document_type_environment_id'] = $request->support_document_type_environment_id ?? $request->documentos_soporte;
            }

            // Eventos RADIAN (Events)
            if ($request->filled('event_type_environment_id') || $request->filled('eventos_radian')) {
                $environmentData['event_type_environment_id'] = $request->event_type_environment_id ?? $request->eventos_radian;
            }

            // Actualizar empresa
            $company->update($environmentData);

            // Actualizar URLs según el ambiente - Invoice
            $invoiceEnvironment = $request->type_environment_id ?? $request->factura_ventas;
            if ($invoiceEnvironment) {
                if ($invoiceEnvironment == 1) {
                    auth()->user()->company->software->update([
                        'url' => 'https://vpfe.dian.gov.co/WcfDianCustomerServices.svc',
                    ]);
                } else {
                    auth()->user()->company->software->update([
                        'url' => 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
                    ]);
                }
            }

            // Actualizar URLs según el ambiente - Payroll
            $payrollEnvironment = $request->payroll_type_environment_id ?? $request->nomina;
            if ($payrollEnvironment) {
                if ($payrollEnvironment == 1) {
                    auth()->user()->company->software->update([
                        'url_payroll' => 'https://vpfe.dian.gov.co/WcfDianCustomerServices.svc',
                    ]);
                } else {
                    auth()->user()->company->software->update([
                        'url_payroll' => 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
                    ]);
                }
            }

            // Actualizar URLs según el ambiente - Equivalent Documents
            $eqdocsEnvironment = $request->eqdocs_type_environment_id ?? $request->pos;
            if ($eqdocsEnvironment) {
                if ($eqdocsEnvironment == 1) {
                    auth()->user()->company->software->update([
                        'url_eqdocs' => 'https://vpfe.dian.gov.co/WcfDianCustomerServices.svc',
                    ]);
                } else {
                    auth()->user()->company->software->update([
                        'url_eqdocs' => 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
                    ]);
                }
            }

            // Actualizar URLs según el ambiente - Support Document
            $supportDocEnvironment = $request->support_document_type_environment_id ?? $request->documentos_soporte;
            if ($supportDocEnvironment) {
                if ($supportDocEnvironment == 1) {
                    auth()->user()->company->software->update([
                        'url_support_document' => 'https://vpfe.dian.gov.co/WcfDianCustomerServices.svc',
                    ]);
                } else {
                    auth()->user()->company->software->update([
                        'url_support_document' => 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
                    ]);
                }
            }

            // Actualizar URLs según el ambiente - Event
            $eventEnvironment = $request->event_type_environment_id ?? $request->eventos_radian;
            if ($eventEnvironment) {
                if ($eventEnvironment == 1) {
                    auth()->user()->company->software->update([
                        'url_event' => 'https://vpfe.dian.gov.co/WcfDianCustomerServices.svc',
                    ]);
                } else {
                    auth()->user()->company->software->update([
                        'url_event' => 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc',
                    ]);
                }
            }

            DB::commit();

            return [
                'success' => true,
                'message' => 'Ambiente actualizado con éxito',
                'company' => $company->fresh(),
            ];
            
        } catch (Exception $e) {
            DB::rollBack();
            
            return response([
                'success' => false,
                'message' => 'Error al actualizar el ambiente',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
    * Borrar Company API
    */
    public function deleteCompany($nit, $dv)
    {
        $company = Company::where('identification_number', '=', $nit)->first();
        $id_user = $company->user_id;
        Customer::where('companies_id', $company->id)->delete();
        Company::where('identification_number', $nit)->delete();
        Document::where('identification_number', $nit)->delete();
        Log::where('user_id', $id_user)->delete();
        User::where('id', $id_user)->delete();
        return [
            'message' => 'Empresa eliminada con exito.',
            'success' => true,
        ];
    }

    /**
    * Destroy Company used by FACTURADOR PRO
    */
    public function destroyCompany(Request $request, $nit, $email)
    {
        // Esta ruta antes no pedía autenticación: cualquiera con NIT y correo podía
        // borrar la empresa y todos sus documentos. Ahora exige el api_token del
        // dueño de la empresa (Bearer), igual que el resto de la API.
        $token = $request->bearerToken();
        $owner = $token ? User::where('email', $email)->where('api_token', $token)->first() : null;

        if (!$owner) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $company = Company::where('identification_number', $nit)
            ->where('user_id', $owner->id)
            ->first();

        if (!$company) {
            return response()->json(['message' => 'La empresa no pertenece a este usuario.'], 403);
        }

        Company::where('identification_number', $nit)->delete();
        Document::where('identification_number', $nit)->delete();
        Log::where('user_id', $owner->id)->delete();
        User::where('email', $email)->delete();

        return response()->json(['message' => 'Empresa eliminada con éxito.', 'success' => true]);
    }

    /**
     * storePlan
     *
     * @param \App\Http\Requests\Api\PlanRequest $request
     *
     * @return \Illuminate\Http\Response
     */
    public function storePlan(PlanRequest $request)
    {
        try {
            $a = TypePlan::where('id', $request->id)->get();
            if(count($a) > 0)
                $plan = TypePlan::updateOrCreate([
                    'id' => $request->id,
                ], [
                    'name' => $request->name ?? $a[0]->name,
                    'qty_docs_invoice' => $request->qty_docs_invoice,
                    'qty_docs_payroll' => $request->qty_docs_payroll,
                    'qty_docs_radian' => $request->qty_docs_radian,
                    'qty_docs_ds' => $request->qty_docs_ds,
                    'period' => $request->period,
                    'state' => $request->state ?? true,
                    'observations' => $request->observations,
                ]);
            else{
                $plan = TypePlan::updateOrCreate([
                    'id' => $request->id,
                ], [
                    'name' => $request->name,
                    'qty_docs_invoice' => $request->qty_docs_invoice,
                    'qty_docs_payroll' => $request->qty_docs_payroll,
                    'qty_docs_radian' => $request->qty_docs_radian,
                    'qty_docs_ds' => $request->qty_docs_ds,
                    'period' => $request->period,
                    'state' => $request->state ?? true,
                    'observations' => $request->observations,
                ]);
            }

            return [
                'success' => true,
                'message' => 'Plan creado/actualizado con éxito',
                'plan' => $plan,
            ];
        } catch (Exception $e) {
            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * storeAdministrator.
     *
     * @param \App\Http\Requests\Api\AdministratorRequest $request
     *
     * @return \Illuminate\Http\Response
     */
    public function storeAdministrator(AdministratorRequest $request)
    {
        try {
            if($request->password)
                $password = $request->password;
            else
                $password = "12345*";

            $a = Administrator::where('identification_number', $request->identification_number)->get();
            if(count($a) > 0)
                $administrator = Administrator::updateOrCreate([
                    'identification_number' => $request->identification_number,
                ], [
                    'dv' => $request->dv,
                    'name' => $request->name,
                    'address' => $request->address,
                    'phone' => $request->phone,
                    'contact_name' => $request->contact_name,
                    'password' => bcrypt($password),
                    'plan' => $request->plan,
                    'state' => $request->state ?? true,
                    'observation' => $request->observation,
                ]);
            else{
                $administrator = Administrator::updateOrCreate([
                    'identification_number' => $request->identification_number,
                ], [
                    'dv' => $request->dv,
                    'name' => $request->name,
                    'address' => $request->address,
                    'phone' => $request->phone,
                    'email' => $request->email,
                    'contact_name' => $request->contact_name,
                    'password' => bcrypt($password),
                    'plan' => $request->plan,
                    'state' => $request->state ?? true,
                    'observation' => $request->observation,
                ]);
            }

            return [
                'success' => true,
                'message' => 'Administrador creado/actualizado con éxito',
                'password' => $password,
            ];
        } catch (Exception $e) {
            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * queryCompany.
     *
     * @param string                                      $nit
     *
     * @return \Illuminate\Http\Response
     */
    public function queryCompany($nit)
    {
        try {
            $company = Company::where('identification_number', $nit)->first();

            if (!$company) {
                return response([
                    'success' => false,
                    'message' => 'No existe una empresa registrada con el NIT: '.$nit,
                ], 404);
            }

            $certificate = $company->certificate;

            return [
                'success' => true,
                'message' => 'Empresa registrada con el NIT: '.$nit,
                'company' => [
                    'identification_number' => $company->identification_number,
                    'dv' => $company->dv,
                    'business_name' => $company->user->name ?? null,
                    'email' => $company->user->email ?? null,
                    'type_document_identification_id' => $company->type_document_identification_id,
                    'type_organization_id' => $company->type_organization_id,
                    'type_regime_id' => $company->type_regime_id,
                    'type_liability_id' => $company->type_liability_id,
                    'type_liability_ids' => $company->type_liability_ids,
                    'department_id' => $company->municipality_id ? ($company->municipality->department_id ?? null) : null,
                    'municipality_id' => $company->municipality_id,
                    'merchant_registration' => $company->merchant_registration,
                    'address' => $company->address,
                    'phone' => $company->phone,
                    'language_id' => $company->language_id,
                    'tax_id' => $company->tax_id,
                    'country_id' => $company->country_id,
                    'type_currency_id' => $company->type_currency_id,
                    'type_operation_id' => $company->type_operation_id,
                    'type_environment_id' => $company->type_environment_id,
                    'payroll_type_environment_id' => $company->payroll_type_environment_id,
                    'eqdocs_type_environment_id' => $company->eqdocs_type_environment_id,
                    'support_document_type_environment_id' => $company->support_document_type_environment_id,
                    'event_type_environment_id' => $company->event_type_environment_id,
                    'graphic_representation_template' => $company->graphic_representation_template,
                    'allow_seller_login' => $company->allow_seller_login,
                    'state' => $company->state,
                ],
                'status' => [
                    'type_environment_name' => $company->type_environment ? $company->type_environment->name : null,
                    'has_software' => (bool) $company->software,
                    'has_certificate' => (bool) $certificate,
                    'certificate_expiration_date' => $certificate ? $certificate->expiration_date : null,
                    'resolutions_count' => $company->resolutions()->count(),
                ],
            ];
        } catch (Exception $e) {
            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * queryAdministrator.
     *
     * @param int                                         $id
     *
     * @return \Illuminate\Http\Response
     */
    public function queryPlan($id = FALSE)
    {
        try {
            if($id)
                $a = TypePlan::where('id', $id)->firstOrFail();
            else
                $a = TypePlan::where('id', '>', 0)->get();
            return [
                'success' => true,
                'message' => 'Plan/es existe/n, informacion del/los plan/es:',
                'data' => $a
            ];
        } catch (Exception $e) {
            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * queryAdministrator.
     *
     * @param int                                         $nit
     *
     * @return \Illuminate\Http\Response
     */
    public function queryAdministrator($nit = FALSE)
    {
        try {
            if($nit)
                $a = Administrator::where('identification_number', $nit)->firstOrFail();
            else
                $a = Administrator::where('identification_number', '>', 0)->get();
            return [
                'success' => true,
                'message' => 'Administrador/es existe/n, informacion del/los administrador/es:',
                'data' => $a
            ];
        } catch (Exception $e) {
            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * queryUsersByAdministrator.
     *
     * @param int                                         $nit
     *
     * @return \Illuminate\Http\Response
     */
    public function queryUsersByAdministrator($nit)
    {
        try {
            $a = Administrator::where('identification_number', $nit)->firstOrFail();
            $u = User::where('id_administrator', $a->id)->get();
            return [
                'success' => true,
                'message' => 'Usuarios registrados al administrador NIT: '.$nit,
                'user' => $u,
            ];
        } catch (Exception $e) {
            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * queryUsersByPlan.
     *
     * @param int                                         $id
     *
     * @return \Illuminate\Http\Response
     */
    public function queryUsersByPlan($id)
    {
        try {
            $a = TypePlan::where('id', $id)->firstOrFail();
            $u = Company::where('type_plan_id', $a->id)->get();
            return [
                'success' => true,
                'message' => 'Usuarios registrados al plan ID: '.$id,
                'user' => $u,
            ];
        } catch (Exception $e) {
            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * infoPlanUser.
     *
     *
     * @return \Illuminate\Http\Response
     */
    public function infoPlanUser()
    {
        $user = auth()->user();
        $company = $user->company;
        if($user->company->type_plan->period == 0){
          $period = "SIN LIMITES - NO PLAN";
          $renovation_date = NULL;
        }
        else
            if($user->company->type_plan->period == 1){
              $period = "MENSUAL";
              $renovation_date = date("Y-m-d H:i:s", strtotime($company->start_plan_date."+ 1 month"));
            }
            else
                if($user->company->type_plan->period == 2){
                  $period = "ANUAL";
                  $renovation_date = date("Y-m-d H:i:s", strtotime($company->start_plan_date."+ 1 year"));
                }
                else
                    if($user->company->type_plan->period == 3){
                        $period = "PAQUETE";
                        $renovation_date = NULL;
                    }

        if($user->company->type_plan2->period == 0){
          $period2 = "SIN LIMITES - NO PLAN";
          $renovation_date2 = NULL;
        }
        else
            if($user->company->type_plan2->period == 1){
              $period2 = "MENSUAL";
              $renovation_date2 = date("Y-m-d H:i:s", strtotime($company->start_plan_date2."+ 1 month"));
            }
            else
                if($user->company->type_plan2->period == 2){
                  $period2 = "ANUAL";
                  $renovation_date2 = date("Y-m-d H:i:s", strtotime($company->start_plan_date2."+ 1 year"));
                }
                else
                    if($user->company->type_plan2->period == 3){
                        $period2 = "PAQUETE";
                        $renovation_date2 = NULL;
                    }

        if($user->company->type_plan3->period == 0){
          $period3 = "SIN LIMITES - NO PLAN";
          $renovation_date3 = NULL;
        }
        else
            if($user->company->type_plan3->period == 1){
              $period3 = "MENSUAL";
              $renovation_date3 = date("Y-m-d H:i:s", strtotime($company->start_plan_date3."+ 1 month"));
            }
            else
                if($user->company->type_plan3->period == 2){
                  $period3 = "ANUAL";
                  $renovation_date3 = date("Y-m-d H:i:s", strtotime($company->start_plan_date3."+ 1 year"));
                }
                else
                    if($user->company->type_plan3->period == 3){
                        $period3 = "PAQUETE";
                        $renovation_date3 = NULL;
                    }

        if($user->company->type_plan4->period == 0){
          $period4 = "SIN LIMITES - NO PLAN";
          $renovation_date4 = NULL;
        }
        else
            if($user->company->type_plan4->period == 1){
              $period4 = "MENSUAL";
              $renovation_date4 = date("Y-m-d H:i:s", strtotime($company->start_plan_date4."+ 1 month"));
            }
            else
                if($user->company->type_plan4->period == 2){
                  $period4 = "ANUAL";
                  $renovation_date4 = date("Y-m-d H:i:s", strtotime($company->start_plan_date4."+ 1 year"));
                }
                else
                    if($user->company->type_plan4->period == 3){
                        $period4 = "PAQUETE";
                        $renovation_date4 = NULL;
                    }

        try {
            if($user->company->absolut_plan_documents == 0)
                return [
                    'success' => true,
                    'message' => 'Informacion del plan vigente para el usuario: '.$company->identification_number,
                    'plan' => $company->type_plan,
                    'period' => $period,
                    'start_plan_date' => $company->start_plan_date,
                    'renovation_date' => $renovation_date,
                    'plan2' => $company->type_plan2,
                    'period2' => $period2,
                    'start_plan_date2' => $company->start_plan_date2,
                    'renovation_date2' => $renovation_date2,
                    'plan3' => $company->type_plan3,
                    'period3' => $period3,
                    'start_plan_date3' => $company->start_plan_date3,
                    'renovation_date3' => $renovation_date3,
                    'plan4' => $company->type_plan4,
                    'period4' => $period4,
                    'start_plan_date4' => $company->start_plan_date4,
                    'renovation_date4' => $renovation_date4,
                    'docs_left_invoice' => $company->type_plan->qty_docs_invoice - $this->qty_docs_period(),
                    'docs_left_payroll' => $company->type_plan2->qty_docs_payroll - $this->qty_docs_period("PAYROLL"),
                    'docs_left_radian' => $company->type_plan3->qty_docs_radian - $this->qty_docs_period("RADIAN"),
                    'docs_left_ds' => $company->type_plan4->qty_docs_ds - $this->qty_docs_period("SUPPORT DOCUMENT"),
                ];
            else
                return [
                    'success' => true,
                    'message' => 'Informacion del plan vigente para el usuario: '.$company->identification_number,
                    'absolut_plan' => "PLAN MIXTO",
                    'absolut_start_plan_date' => $company->absolut_start_plan_date,
                    'absolut_plan_documents' => $company->absolut_plan_documents,
                    'docs_left_absolut' => $company->absolut_plan_documents - $this->qty_docs_period("ABSOLUT"),
                ];
        } catch (Exception $e) {
            return response([
                'message' => 'Internal Server Error',
                'payload' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Tipos de documento con plantilla configurable de forma independiente.
     * 'folder' es la carpeta de vistas en resources/views/pdfs, 'column' la
     * columna en companies e 'image' la subcarpeta en public donde estan las
     * imagenes de vista previa. Sin type se asume 'invoice' (comportamiento
     * original: graphic_representation_template). NC/ND siguen la de facturas.
     */
    private const TEMPLATE_TYPES = [
        'factura' => ['name' => 'Factura Electrónica', 'folder' => 'invoice', 'column' => 'graphic_representation_template', 'image' => 'pdf'],
        'pos' => ['name' => 'Documento Equivalente (POS)', 'folder' => 'pos', 'column' => 'eqdocs_template', 'image' => 'pdf/eqdocs'],
        'soporte' => ['name' => 'Documento Soporte', 'folder' => 'support', 'column' => 'support_document_template', 'image' => 'pdf/support-document'],
        'nomina' => ['name' => 'Nómina Electrónica', 'folder' => 'payroll', 'column' => 'payroll_template', 'image' => 'pdf/payroll'],
    ];

    /**
     * Alias aceptados en 'type' que se normalizan al tipo canónico (en español).
     * Incluye los slugs antiguos en inglés (retrocompat) y variantes del
     * documento soporte, para que cualquier cliente —viejo o nuevo— funcione.
     */
    private const TEMPLATE_TYPE_ALIASES = [
        'invoice' => 'factura',
        'eqdocs' => 'pos',
        'support-document' => 'soporte',
        'payroll' => 'nomina',
        'documentosoporte' => 'soporte',
        'documento-soporte' => 'soporte',
        'documento_soporte' => 'soporte',
    ];

    /**
     * Normaliza el 'type' recibido al tipo canónico en español.
     * - null/vacío  => 'factura' (retrocompat: sin type = facturas).
     * - canónico o alias conocido => su clave canónica.
     * - desconocido => null (el llamador responde con error + valid_types).
     */
    private function normalizeType($type): ?string
    {
        if ($type === null || $type === '') {
            return 'factura';
        }
        $key = strtolower(trim((string) $type));
        if (isset(self::TEMPLATE_TYPES[$key])) {
            return $key;
        }
        return self::TEMPLATE_TYPE_ALIASES[$key] ?? null;
    }

    /**
     * Lista amigable de tipos de documento aceptados en el campo 'type':
     * el valor a enviar ('type') y su nombre legible ('name').
     */
    private function validTypesList(): array
    {
        $list = [];
        foreach (self::TEMPLATE_TYPES as $type => $cfg) {
            $list[] = ['type' => $type, 'name' => $cfg['name']];
        }
        return $list;
    }

    /**
     * Ids de plantillas completas (con header{N} y footer{N} propios) que hay
     * en una carpeta de vistas, ordenados ascendente. Se excluyen las tirillas
     * por request de factura (7/9): aunque tienen header{N}/footer{N}, estos van
     * vacios y solo sirven a la generacion por is_tirilla2/is_tirilla58, no como
     * plantilla fija seleccionable.
     */
    private function availableTemplateIds(string $folder): array
    {
        $excluded = ['invoice' => [7, 9]];
        $skip = $excluded[$folder] ?? [];
        $path = resource_path("views/pdfs/{$folder}/");
        $ids = [];
        foreach (File::files($path) as $file) {
            if (preg_match('/template(\d+)\.blade\.php$/', $file->getFilename(), $m)
                && !in_array((int) $m[1], $skip, true)
                && File::exists("{$path}header{$m[1]}.blade.php")
                && File::exists("{$path}footer{$m[1]}.blade.php")) {
                $ids[] = (int) $m[1];
            }
        }
        sort($ids);
        return $ids;
    }

    /**
     * Obtener las plantillas disponibles.
     */
    public function getTemplates(Request $request)
    {
        $rawType = $request->query('type');
        $type = $this->normalizeType($rawType);

        if ($type === null) {
            return response()->json([
                'success' => false,
                'error' => "El tipo de documento \"{$rawType}\" no es válido.",
                'message' => 'Envía en el campo "type" uno de estos valores (usa el valor, no el nombre).',
                'valid_types' => $this->validTypesList(),
            ], 422);
        }

        $typeName = self::TEMPLATE_TYPES[$type]['name'];
        $column = self::TEMPLATE_TYPES[$type]['column'];
        // Imagenes de vista previa por tipo de documento (subcarpeta en public)
        $imageBaseUrl = asset(self::TEMPLATE_TYPES[$type]['image']);

        $company = auth()->user()->company;

        // Plantillas completas del tipo, ordenadas ascendente. Se conserva el
        // formato anterior (id como string, name = archivo blade) para no romper
        // integraciones existentes, y se agrega 'label' legible ("Plantilla N").
        $availableIds = $this->availableTemplateIds(self::TEMPLATE_TYPES[$type]['folder']);
        $templates = [];
        foreach ($availableIds as $id) {
            $templates[] = [
                'id' => (string) $id,                 // formato anterior
                'name' => "template{$id}.blade.php",  // formato anterior
                'label' => "Plantilla {$id}",         // nuevo: nombre legible para mostrar
                'image_url' => $imageBaseUrl . "/template{$id}.png",
            ];
        }

        // Plantilla configurada para este tipo; si esta en NULL rige la de facturas.
        $current = (int) ($company->{$column} ?? $company->graphic_representation_template);

        return response()->json([
            'success' => true,
            'message' => "Estas son las plantillas disponibles para {$typeName}.",
            'type' => $type,
            'type_name' => $typeName,
            'current' => $current,
            // indica si 'current' esta entre las plantillas de esta lista; puede ser
            // false si el tipo hereda la plantilla de facturas y esa no existe aqui.
            'current_available' => in_array($current, $availableIds, true),
            // tipos aceptados en el campo 'type' (valor a enviar + nombre legible)
            'valid_types' => $this->validTypesList(),
            'templates' => $templates,
        ]);
    }

    /**
     * Actualizar la plantilla de una empresa.
     */
    public function updateTemplate(Request $request)
    {
        $rawType = $request->input('type');
        $type = $this->normalizeType($rawType);

        // Tipo de documento valido: se informan los aceptados para el JSON.
        if ($type === null) {
            return response()->json([
                'success' => false,
                'error' => "El tipo de documento \"{$rawType}\" no es válido.",
                'message' => 'Envía en el campo "type" uno de estos valores (usa el valor, no el nombre).',
                'valid_types' => $this->validTypesList(),
            ], 422);
        }

        $typeName = self::TEMPLATE_TYPES[$type]['name'];
        $folder = self::TEMPLATE_TYPES[$type]['folder'];
        $column = self::TEMPLATE_TYPES[$type]['column'];
        // Ids disponibles para este tipo (se devuelven en los errores para que
        // el cliente sepa exactamente que puede enviar).
        $available = $this->availableTemplateIds($folder);

        // 'id' debe ser un entero positivo. Se usa para armar el nombre de la
        // vista, asi que no debe aceptar rutas ni cadenas arbitrarias; se toleran
        // ceros a la izquierda y espacios (ej. "08" o " 8 " -> 8).
        $rawId = is_scalar($request->id) ? trim((string) $request->id) : '';
        if ($rawId === '' || !ctype_digit($rawId) || (int) $rawId < 1) {
            return response()->json([
                'success' => false,
                'error' => 'El campo "id" es obligatorio y debe ser el número de una plantilla.',
                'message' => "Envía en el campo \"id\" uno de los números de plantilla disponibles para {$typeName}.",
                'type' => $type,
                'type_name' => $typeName,
                'available_templates' => $available,
            ], 422);
        }

        $template = (int) $rawId;

        // La plantilla debe existir completa (cuerpo + header + footer) para el tipo.
        if (!in_array($template, $available, true)) {
            return response()->json([
                'success' => false,
                'error' => "La plantilla número {$template} no está disponible para {$typeName}.",
                'message' => "Envía en el campo \"id\" uno de los números de plantilla disponibles para {$typeName}.",
                'type' => $type,
                'type_name' => $typeName,
                'available_templates' => $available,
            ], 404);
        }

        // Guardar en la columna del tipo de documento
        $company = auth()->user()->company;
        $company->{$column} = $template;
        $company->save();

        return response()->json([
            'success' => true,
            'message' => "La plantilla de {$typeName} se actualizó a la número {$template} correctamente.",
            'type' => $type,
            'type_name' => $typeName,
            'template' => $template,
        ]);
    }
};
